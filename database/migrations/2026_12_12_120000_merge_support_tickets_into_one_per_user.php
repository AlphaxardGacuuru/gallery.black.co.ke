<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * Each person now has one support conversation holding their whole
 * history, so their tickets are merged into the most recently active one.
 */
return new class extends Migration
{
    /** The status a merged conversation keeps: whichever needs the most attention. */
    private const STATUS_PRIORITY = ['needs_agent', 'in_progress', 'open', 'resolved', 'closed'];

    public function up(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            // When the conversation was started or last reopened, so the
            // assistant's reply limit counts from there.
            $table->timestamp('opened_at')
                ->nullable()
                ->after('status');
        });

        DB::table('support_tickets')
            ->orderByDesc('updated_at')
            ->get(['id', 'user_id', 'status', 'attachments'])
            ->groupBy('user_id')
            ->filter(fn (Collection $tickets) => $tickets->count() > 1)
            ->each(function (Collection $tickets) {
                $kept = $tickets->first();
                $mergedIds = $tickets->slice(1)
                    ->pluck('id');

                $attachments = $tickets->flatMap(fn (object $ticket) => json_decode($ticket->attachments ?? '[]', true) ?: [])
                    ->values();

                DB::table('support_ticket_messages')
                    ->whereIn('support_ticket_id', $mergedIds)
                    ->update(['support_ticket_id' => $kept->id]);

                DB::table('support_tickets')
                    ->where('id', $kept->id)
                    ->update([
                        'status' => collect(self::STATUS_PRIORITY)
                            ->first(fn (string $status) => $tickets->contains('status', $status), $kept->status),
                        'attachments' => $attachments->isEmpty() ? null : $attachments->toJson(),
                    ]);

                DB::table('support_tickets')
                    ->whereIn('id', $mergedIds)
                    ->delete();
            });

        DB::table('support_tickets')
            ->update(['opened_at' => now()]);

        Schema::table('support_tickets', function (Blueprint $table) {
            $table->unique('user_id');
        });
    }

    /** The merged tickets can't be split apart again. */
    public function down(): void
    {
        Schema::table('support_tickets', function (Blueprint $table) {
            // MySQL uses the unique index for the user_id foreign key, so it
            // needs a plain one before the unique one can go.
            $table->index('user_id');
            $table->dropUnique(['user_id']);
            $table->dropColumn('opened_at');
        });
    }
};
