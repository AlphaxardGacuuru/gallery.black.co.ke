<?php

namespace App\Listeners;

use App\Events\LeaderboardChallengeEndedEvent;
use App\Models\LeaderboardChallengeWinner;
use App\Notifications\LeaderboardChallengeWonNotification;

class LeaderboardChallengeEndedListener
{
    public function handle(LeaderboardChallengeEndedEvent $event): void
    {
        $this->notifyWinners($event);
    }

    private function notifyWinners(LeaderboardChallengeEndedEvent $event): void
    {
        $event->winners
            // Seed accounts' emails are on a domain with no inbox.
            ->filter(fn(LeaderboardChallengeWinner $winner) => $winner->user && ! $winner->user->is_seed)
            ->each(fn(LeaderboardChallengeWinner $winner) => $winner->user->notify(
                new LeaderboardChallengeWonNotification($winner)
            ));
    }
}
