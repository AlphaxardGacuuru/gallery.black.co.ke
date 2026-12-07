<?php

namespace App\Console\Commands;

use App\Events\LeaderboardChallengeEndedEvent;
use App\Models\PhotoCompetition;
use App\Models\Setting;
use App\Services\LeaderboardChallengeService;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:end-leaderboard-challenge')]
#[Description('Pays last month\'s prizes to the top of the leaderboard, once every weekly challenge in it has ended.')]
class EndLeaderboardChallenge extends Command
{
    /**
     * Runs every hour (routes/console.php), so a weekly challenge that
     * ends late on the last day, or a scheduler that was down, only delays
     * it. SETTING_LAST_FINALIZED makes sure each month is done once, so
     * prizes set later never apply to a month that's already over.
     */
    public function handle(LeaderboardChallengeService $leaderboardChallenge): int
    {
        $month = now()->subMonthNoOverflow()->startOfMonth();

        $lastFinalized = Setting::query()
            ->where('key', LeaderboardChallengeService::SETTING_LAST_FINALIZED)
            ->value('value');

        if ($lastFinalized !== null && $lastFinalized >= $month->format('Y-m')) {
            return self::SUCCESS;
        }

        $stillRunning = $leaderboardChallenge->competitions($month)
            ->contains('status', PhotoCompetition::STATUS_ACTIVE);

        if ($stillRunning) {
            $this->components->warn("A challenge ending in {$month->format('F Y')} is still running.");

            return self::SUCCESS;
        }

        $winners = $leaderboardChallenge->finalize($month);

        Setting::query()
            ->updateOrCreate(['key' => LeaderboardChallengeService::SETTING_LAST_FINALIZED], ['value' => $month->format('Y-m')]);

        if ($winners->isNotEmpty()) {
            LeaderboardChallengeEndedEvent::dispatch($month, $winners);
        }

        $this->components->info("Ended the {$month->format('F Y')} leaderboard challenge. Winners: {$winners->count()}");

        return self::SUCCESS;
    }
}
