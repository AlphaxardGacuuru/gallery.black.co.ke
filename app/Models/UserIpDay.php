<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Prunable;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

/**
 * An IP address a user used the app from on a given day, one row per user,
 * address and day (see User::recordIp()). Used to find related accounts.
 * Kept as long as sign-ins.
 */
class UserIpDay extends Model
{
    use HasUuids, Prunable;

    public const RETENTION_DAYS = UserLogin::RETENTION_DAYS;

    public const UPDATED_AT = null;

    protected $fillable = [
        'user_id',
        'ip_address',
        'seen_on',
    ];

    protected $casts = [
        'seen_on' => 'date',
    ];

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function prunable(): Builder
    {
        return static::query()
            ->where('seen_on', '<', now()->subDays(self::RETENTION_DAYS)->toDateString());
    }
}
