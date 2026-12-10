<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks entries submitted with a paid extra entry, so the Compete page
     * can badge them. Existing ones are every entry after a buyer's first
     * in the competition they bought it for.
     */
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->boolean('is_extra_entry')
                ->default(false)
                ->after('caption');
        });

        DB::table('photo_slot_purchases')
            ->where('type', 'extra_entry')
            ->where('status', 'paid')
            ->select('competition_id', 'user_id')
            ->distinct()
            ->get()
            ->each(function (object $purchase) {
                $extraIds = DB::table('photos')
                    ->where('competition_id', $purchase->competition_id)
                    ->where('user_id', $purchase->user_id)
                    ->orderBy('created_at')
                    ->pluck('id')
                    ->slice(1);

                DB::table('photos')
                    ->whereIn('id', $extraIds)
                    ->update(['is_extra_entry' => true]);
            });
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('is_extra_entry');
        });
    }
};
