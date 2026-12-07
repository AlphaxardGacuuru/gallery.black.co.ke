<?php

namespace App\Services;

use App\Models\PhotoCompetitionWinner;
use App\Models\User;
use Illuminate\Database\Eloquent\Builder;

/**
 * The leaderboard's ranking, shared by the Leaderboard page, profiles and
 * the monthly leaderboard challenge.
 */
class LeaderboardService
{
    /**
     * Highest placement a leaderboard counts (prize tiers stop at 10).
     */
    public const POSITIONS = 10;

    /**
     * Every user who has posted (seed accounts included), ranked by their
     * placements: most 1st places first, ties broken by most 2nd places,
     * then 3rd, and so on. Anyone still tied falls back to how many photos
     * they've posted.
     */
    public static function query(): Builder
    {
        $positions = range(1, self::POSITIONS);

        $placements = PhotoCompetitionWinner::query()
            ->select('user_id')
            ->groupBy('user_id');

        foreach ($positions as $position) {
            $placements->selectRaw(
                "SUM(CASE WHEN position = ? THEN 1 ELSE 0 END) AS position_{$position}_count",
                [$position]
            );
        }

        $users = User::query()
            ->whereHas('photos')
            ->leftJoinSub($placements, 'placements', 'placements.user_id', '=', 'users.id')
            ->select('users.*')
            ->withCount('photos');

        foreach ($positions as $position) {
            $column = "position_{$position}_count";

            $users->selectRaw("COALESCE(placements.{$column}, 0) AS {$column}")
                ->orderByDesc($column);
        }

        return $users->orderByDesc('photos_count')
            ->orderBy('users.id');
    }
}
