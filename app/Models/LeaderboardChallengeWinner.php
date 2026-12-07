<?php

namespace App\Models;

use Database\Factories\LeaderboardChallengeWinnerFactory;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * One prize-winning place on the leaderboard at the end of a month (see
 * LeaderboardChallengeService). Paid the same way as a weekly winner:
 * kopokopo_reference while the transfer is in flight, prize_paid_at once
 * Kopokopo confirms it.
 */
class LeaderboardChallengeWinner extends Model
{
    /** @use HasFactory<LeaderboardChallengeWinnerFactory> */
    use HasFactory, HasUuids;

    protected $fillable = [
        'month',
        'user_id',
        'position',
        'prize_amount',
        'prize_paid_at',
        'kopokopo_reference',
    ];

    protected $casts = [
        'month' => 'date',
        'position' => 'integer',
        'prize_amount' => 'integer',
        'prize_paid_at' => 'datetime',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
