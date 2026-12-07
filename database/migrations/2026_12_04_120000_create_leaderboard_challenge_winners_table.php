<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /**
     * Run the migrations.
     */
    public function up(): void
    {
        Schema::create('leaderboard_challenge_winners', function (Blueprint $table) {
            $table->uuid('id')->primary();
            // The first day of the month the challenge covered.
            $table->date('month');
            $table->foreignUuid('user_id')
                ->constrained()
                ->cascadeOnDelete();
            $table->unsignedTinyInteger('position');
            $table->unsignedInteger('prize_amount');
            $table->timestamp('prize_paid_at')->nullable();
            $table->string('kopokopo_reference')->nullable();
            $table->timestamps();

            $table->unique(['month', 'position']);
            $table->index('kopokopo_reference');
        });
    }

    /**
     * Reverse the migrations.
     */
    public function down(): void
    {
        Schema::dropIfExists('leaderboard_challenge_winners');
    }
};
