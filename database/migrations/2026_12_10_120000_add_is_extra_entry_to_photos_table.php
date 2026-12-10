<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Marks every entry after a person's first in a competition, so the
     * Compete page can badge them. A real person only gets one by buying
     * an extra entry; seed accounts post several a week.
     */
    public function up(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->boolean('is_extra_entry')
                ->default(false)
                ->after('caption');
        });

        DB::table('photos')
            ->orderBy('created_at')
            ->get(['id', 'competition_id', 'user_id'])
            ->groupBy(fn (object $photo) => "{$photo->competition_id}:{$photo->user_id}")
            ->flatMap(fn ($entries) => $entries
                ->slice(1)
                ->pluck('id'))
            ->chunk(500)
            ->each(fn ($ids) => DB::table('photos')
                ->whereIn('id', $ids)
                ->update(['is_extra_entry' => true]));
    }

    public function down(): void
    {
        Schema::table('photos', function (Blueprint $table) {
            $table->dropColumn('is_extra_entry');
        });
    }
};
