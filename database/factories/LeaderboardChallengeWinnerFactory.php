<?php

namespace Database\Factories;

use App\Models\LeaderboardChallengeWinner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<LeaderboardChallengeWinner>
 */
class LeaderboardChallengeWinnerFactory extends Factory
{
    /**
     * Define the model's default state.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'month' => now()->subMonth()->startOfMonth()->toDateString(),
            'user_id' => User::factory(),
            'position' => 1,
            'prize_amount' => 1000,
            'prize_paid_at' => null,
            'kopokopo_reference' => null,
        ];
    }
}
