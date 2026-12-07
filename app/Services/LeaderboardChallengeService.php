<?php

namespace App\Services;

use App\Models\LeaderboardChallengeWinner;
use App\Models\PhotoCompetition;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;
use Illuminate\Support\Str;

/**
 * The monthly leaderboard challenge: at the end of every month, whoever is
 * at the top of the leaderboard (LeaderboardService) wins the prizes an
 * admin set (prizeTiers()). Everyone on the leaderboard can win, seed
 * accounts included.
 */
class LeaderboardChallengeService
{
    public const SETTING_PRIZE_TIERS = 'leaderboard_prize_tiers';

    /** The last month finalize() ran for, as "2026-11". */
    public const SETTING_LAST_FINALIZED = 'leaderboard_last_finalized_month';

    /**
     * KES for 1st to 10th place. All 0 (no monthly prizes) until an admin
     * sets them on the Photo Competitions page.
     *
     * @return array<int, int>
     */
    public static function prizeTiers(): array
    {
        $tiers = Setting::query()
            ->where('key', self::SETTING_PRIZE_TIERS)
            ->value('value') ?? [];

        return collect($tiers)
            ->map(fn($tier) => (int) $tier)
            ->take(LeaderboardService::POSITIONS)
            ->pad(LeaderboardService::POSITIONS, 0)
            ->all();
    }

    /**
     * The weekly challenges ending in $month, whose results have to be in
     * before the month's winners are read off the leaderboard.
     *
     * @return Collection<int, PhotoCompetition>
     */
    public function competitions(CarbonInterface $month): Collection
    {
        return PhotoCompetition::query()
            ->whereIn('status', [PhotoCompetition::STATUS_ACTIVE, PhotoCompetition::STATUS_ENDED])
            ->whereBetween('ends_at', [$month->copy()->startOfMonth(), $month->copy()->endOfMonth()])
            ->get();
    }

    /**
     * Record $month's prize winners from the leaderboard as it stands, once.
     * Tiers are contiguous by convention like the weekly ones, so the first
     * KES 0 tier ends them. A seed account's prize is marked paid straight
     * away, the same as a weekly seed winner, since there's nobody to pay.
     * Returns the winners recorded, empty when there were none or the month
     * was already done.
     *
     * @return Collection<int, LeaderboardChallengeWinner>
     */
    public function finalize(CarbonInterface $month): Collection
    {
        $month = $month->copy()->startOfMonth();

        if (LeaderboardChallengeWinner::query()->whereDate('month', $month)->exists()) {
            return collect();
        }

        $tiers = static::prizeTiers();
        $now = now();

        $rows = LeaderboardService::query()
            ->limit(LeaderboardService::POSITIONS)
            ->get()
            ->values()
            ->map(fn(User $user, int $index) => [
                'id' => (string) Str::uuid(),
                'month' => $month->toDateString(),
                'user_id' => $user->id,
                'position' => $index + 1,
                'prize_amount' => $tiers[$index] ?? 0,
                'prize_paid_at' => $user->is_seed ? $now : null,
                'created_at' => $now,
                'updated_at' => $now,
            ])
            ->takeWhile(fn(array $row) => $row['prize_amount'] > 0);

        LeaderboardChallengeWinner::query()
            ->insert($rows->all());

        return LeaderboardChallengeWinner::query()
            ->with('user')
            ->whereDate('month', $month)
            ->orderBy('position')
            ->get();
    }
}
