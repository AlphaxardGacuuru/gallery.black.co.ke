<?php

namespace App\Events;

use App\Models\LeaderboardChallengeWinner;
use Carbon\CarbonInterface;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Collection;

class LeaderboardChallengeEndedEvent
{
    use Dispatchable;

    /**
     * @param  Collection<int, LeaderboardChallengeWinner>  $winners
     */
    public function __construct(
        public CarbonInterface $month,
        public Collection $winners,
    ) {}
}
