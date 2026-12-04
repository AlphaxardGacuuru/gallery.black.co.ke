<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('user_ip_days', function (Blueprint $table) {
            $table->uuid('id')->primary();
            $table->foreignUuid('user_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->string('ip_address', 45);
            $table->date('seen_on');
            $table->timestamp('created_at')->nullable();

            $table->unique(['user_id', 'ip_address', 'seen_on']);
            $table->index(['ip_address', 'seen_on']);
            $table->index('seen_on');
        });

        // Start with the IPs sign-ins already recorded.
        DB::table('user_logins')
            ->whereNotNull('ip_address')
            ->selectRaw('user_id, ip_address, DATE(created_at) AS seen_on, MIN(created_at) AS created_at')
            ->groupBy('user_id', 'ip_address', DB::raw('DATE(created_at)'))
            ->orderBy('user_id')
            ->chunk(500, fn (Collection $rows) => DB::table('user_ip_days')
                ->insertOrIgnore($rows
                    ->map(fn (object $row) => ['id' => (string) Str::uuid(), ...(array) $row])
                    ->all()));
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('user_ip_days');
    }
};
