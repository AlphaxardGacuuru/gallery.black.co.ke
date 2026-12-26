<?php

namespace App\Models;

use App\Enums\UserEventName;
use App\Http\Services\KopokopoTransferService;
use App\Http\Services\ReferralService;
use App\Services\EventRecorder;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Concerns\HasUuids;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class Referral extends Model
{
    use HasFactory, HasUuids;

    /** user.referred source for a sign-up through a referral link. */
    public const SOURCE_LINK = 'link';

    /** user.referred source for an admin crediting a referrer by hand. */
    public const SOURCE_ADMIN = 'admin';

    protected $fillable = [
        'referrer_id',
        'referred_id',
        'reward_rate',
        'photo_bonus_rate',
        'paid_at',
        'amount_paid',
        'kopokopo_reference',
        'photo_bonus_amount',
        'photo_bonus_reference',
        'photo_bonus_paid_at',
    ];

    protected $casts = [
        'reward_rate' => 'decimal:2',
        'photo_bonus_rate' => 'decimal:2',
        'paid_at' => 'datetime',
        'amount_paid' => 'decimal:2',
        'photo_bonus_amount' => 'decimal:2',
        'photo_bonus_paid_at' => 'datetime',
    ];

    /**
     * Fix the referral's worth at the price in effect when it's made, so
     * raising (or lowering) the reward later only affects new referrals.
     */
    protected static function booted(): void
    {
        static::creating(function (Referral $referral) {
            if ($referral->reward_rate !== null && $referral->photo_bonus_rate !== null) {
                return;
            }

            ['threshold' => $threshold, 'rewardAmount' => $rewardAmount, 'photoBonusAmount' => $photoBonusAmount]
                = app(ReferralService::class)->settings();

            // Both are set per batch, so each referral carries its share.
            $referral->reward_rate ??= $threshold > 0 ? round($rewardAmount / $threshold, 2) : 0;
            $referral->photo_bonus_rate ??= $threshold > 0 ? round($photoBonusAmount / $threshold, 2) : 0;
        });
    }

    public function referrer(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function referred(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    /**
     * Not yet paid, and not already in the middle of a payout attempt
     * (kopokopo_reference is set between initiating a transfer and
     * Kopokopo's webhook confirming it, see
     * KopokopoTransferService::payReferrer()), otherwise the same batch
     * could be paid out twice while the first transfer is still pending.
     */
    public function scopeUnpaid(Builder $query): Builder
    {
        return $query->whereNull('paid_at')->whereNull('kopokopo_reference');
    }

    /**
     * Referrals whose referred user has posted at least one photo and whose
     * photo bonus hasn't been paid or started paying yet (same in-flight
     * rule as scopeUnpaid(), via photo_bonus_reference).
     */
    public function scopeUnpaidPhotoBonus(Builder $query): Builder
    {
        return $query
            ->whereNull('photo_bonus_paid_at')
            ->whereNull('photo_bonus_reference')
            ->whereHas('referred.photos');
    }

    /**
     * Annotate each referral with whether the referred user has posted a
     * photo yet (referred_has_posted), via a correlated exists() subquery.
     */
    public function scopeWithReferredHasPosted(Builder $query): Builder
    {
        if (is_null($query->getQuery()->columns)) {
            $query->select('referrals.*');
        }

        return $query->addSelect([
            'referred_has_posted' => Photo::query()
                ->selectRaw('1')
                ->whereColumn('photos.user_id', 'referrals.referred_id')
                ->limit(1),
        ]);
    }

    /**
     * How much $referrerId is currently owed. Every full $threshold-sized
     * group of their still-unpaid referrals is paid, each referral at its
     * own reward_rate (the price when it was made), so older referrals
     * aren't re-priced when the reward changes. Partial groups short of
     * the threshold aren't paid yet. The photo bonus works the same way:
     * every full $threshold-sized group of referrals whose referred user has
     * posted a photo is paid, each at its own photo_bonus_rate, once per
     * referral. Referrals of flagged users don't count.
     *
     * @return array{batches: int, referralIds: array<int, string>, totalAmount: float, photoBonusReferralIds: array<int, string>}
     */
    public static function eligiblePayout(string $referrerId, int $threshold): array
    {
        if ($threshold < 1) {
            return [
                'batches' => 0,
                'referralIds' => [],
                'totalAmount' => 0.0,
                'photoBonusReferralIds' => [],
            ];
        }

        $posted = static::query()
            ->where('referrer_id', $referrerId)
            ->whereHas('referred', fn($query) => $query->unflagged())
            ->unpaidPhotoBonus()
            ->where('photo_bonus_rate', '>', 0)
            ->oldest('created_at')
            ->get(['id', 'photo_bonus_rate']);

        $photoBonuses = $posted->take(intdiv($posted->count(), $threshold) * $threshold);
        $photoBonusTotal = (float) $photoBonuses->sum('photo_bonus_rate');

        $unpaid = static::query()
            ->where('referrer_id', $referrerId)
            ->whereHas('referred', fn($query) => $query->unflagged())
            ->unpaid()
            ->oldest('created_at')
            ->get(['id', 'reward_rate']);

        $batches = intdiv($unpaid->count(), $threshold);
        $covered = $unpaid->take($batches * $threshold);

        return [
            'batches' => $batches,
            'referralIds' => $covered->pluck('id')->values()->all(),
            'totalAmount' => round((float) $covered->sum('reward_rate') + $photoBonusTotal, 2),
            'photoBonusReferralIds' => $photoBonuses->pluck('id')->all(),
        ];
    }

    /**
     * Credit $referrerId with referring $referred, unless it's missing,
     * self-referral, the referrer doesn't exist, or $referred is already
     * credited to someone (each user can only ever be referred once).
     */
    public static function record(?string $referrerId, User $referred): void
    {
        if (! $referrerId || $referrerId === $referred->id) {
            return;
        }

        if (! User::query()->whereKey($referrerId)->exists()) {
            return;
        }

        $referral = static::query()->firstOrCreate(
            ['referred_id' => $referred->id],
            ['referrer_id' => $referrerId]
        );

        if ($referral->wasRecentlyCreated) {
            app(EventRecorder::class)->record(
                UserEventName::REFERRED,
                $referred,
                source: self::SOURCE_LINK,
                properties: ['referrer_id' => $referrerId],
            );
        }
    }

    /**
     * What the Kopokopo wallet needs to pay every referrer what they're
     * currently owed (see eligiblePayout()). Each referrer is paid in one
     * transfer, so each costs one fee.
     *
     * @return array{payouts: int, rewards: int, fees: int, total: int}
     */
    public static function payoutTotals(int $threshold): array
    {
        $owed = static::query()
            ->distinct()
            ->pluck('referrer_id')
            ->map(fn(string $referrerId) => static::eligiblePayout($referrerId, $threshold)['totalAmount'])
            ->filter(fn(float $amount) => $amount > 0);

        $rewards = (int) ceil($owed->sum());
        $fees = $owed->count() * KopokopoTransferService::TRANSFER_FEE;

        return [
            'payouts' => $owed->count(),
            'rewards' => $rewards,
            'fees' => $fees,
            'total' => $rewards + $fees,
        ];
    }

    /**
     * Headline referral numbers, shared by the admin referrals page and the
     * admin dashboard so the two can't disagree. Both paid and pending
     * include photo bonuses (see paidAndPending()).
     *
     * @return array{totalReferrals: int, totalReferrers: int, totalPaidOut: int, totalPendingPayout: int}
     */
    public static function summary(): array
    {
        ['paid' => $paid, 'pending' => $pending] = static::paidAndPending(static::query());

        return [
            'totalReferrals' => static::query()->count(),
            'totalReferrers' => static::query()->distinct()->count('referrer_id'),
            'totalPaidOut' => (int) round($paid),
            'totalPendingPayout' => (int) round($pending),
        ];
    }

    /**
     * What $referrerId has been paid, what's on its way to them, and what
     * they're owed but hasn't been sent yet (see eligiblePayout()), for
     * their own referrals page.
     *
     * @return array{paid: float, pending: float, owed: float}
     */
    public static function earnings(string $referrerId, int $threshold): array
    {
        return [
            ...static::paidAndPending(static::query()->where('referrer_id', $referrerId)),
            'owed' => static::eligiblePayout($referrerId, $threshold)['totalAmount'],
        ];
    }

    /**
     * Rewards and photo bonuses among $referrals, split by payout state.
     * They only count as paid once Kopokopo's webhook confirms them
     * (paid_at/photo_bonus_paid_at); ones initiated but not yet confirmed
     * are pending.
     *
     * @return array{paid: float, pending: float}
     */
    private static function paidAndPending(Builder $referrals): array
    {
        return [
            'paid' => round(
                (float) $referrals->clone()->whereNotNull('paid_at')->sum('amount_paid')
                + (float) $referrals->clone()->whereNotNull('photo_bonus_paid_at')->sum('photo_bonus_amount'),
                2
            ),
            'pending' => round(
                (float) $referrals->clone()
                    ->whereNull('paid_at')
                    ->whereNotNull('kopokopo_reference')
                    ->sum('amount_paid')
                + (float) $referrals->clone()
                    ->whereNull('photo_bonus_paid_at')
                    ->whereNotNull('photo_bonus_reference')
                    ->sum('photo_bonus_amount'),
                2
            ),
        ];
    }
}
