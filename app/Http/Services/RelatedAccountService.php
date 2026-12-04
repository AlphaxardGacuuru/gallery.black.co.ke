<?php

namespace App\Http\Services;

use App\Models\MPESATransaction;
use App\Models\User;
use Illuminate\Database\Query\JoinClause;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

/**
 * Accounts that may belong to the same person as a given user, for admins
 * to judge. Two kinds of link:
 *
 * - An M-Pesa number. Payments are matched to the account holding the
 *   paying number and each number can only be on one account, so a shared
 *   number means it moved from one account to the other. A strong link.
 * - An IP address either used (UserIpDay). Mobile data puts thousands of
 *   people behind the same IP, so one shared day means little, while many
 *   days, or home wifi, mean more.
 */
class RelatedAccountService extends Service
{
    public const LIMIT = 50;

    /**
     * Strongest first: a shared M-Pesa number, then the most days on the
     * same IP on the same day, then the most shared IPs.
     *
     * @return Collection<int, array{user: User, mpesaNumbers: array<int, string>, ips: Collection<int, object>}>
     */
    public function forUser(User $user): Collection
    {
        $ips = $this->sharedIps($user)
            ->groupBy('user_id');
        $numbers = $this->sharedMpesaNumbers($user);

        return User::query()
            ->whereKey($ips->keys()->merge($numbers->keys())->unique()->all())
            ->where('is_seed', false)
            ->get()
            ->map(fn (User $related) => [
                'user' => $related,
                'mpesaNumbers' => $numbers->get($related->id, collect())->all(),
                'ips' => $ips->get($related->id, collect())
                    ->sortByDesc('same_days')
                    ->values(),
            ])
            ->sortByDesc(fn (array $match) => [
                count($match['mpesaNumbers']) > 0 ? 1 : 0,
                $match['ips']->sum('same_days'),
                $match['ips']->count(),
            ])
            ->take(self::LIMIT)
            ->values();
    }

    /**
     * One row per other user and IP address $user also used: how many days
     * they used it, how many of those $user used it too, and when they last
     * did.
     *
     * @return Collection<int, object{user_id: string, ip_address: string, days: int, same_days: int, last_seen_on: string}>
     */
    private function sharedIps(User $user): Collection
    {
        return DB::table('user_ip_days as mine')
            ->join('user_ip_days as other', function (JoinClause $join) {
                $join->on('other.ip_address', '=', 'mine.ip_address')
                    ->on('other.user_id', '<>', 'mine.user_id');
            })
            ->where('mine.user_id', $user->id)
            ->select('other.user_id', 'other.ip_address')
            ->selectRaw('COUNT(DISTINCT other.seen_on) AS days')
            ->selectRaw('COUNT(DISTINCT CASE WHEN other.seen_on = mine.seen_on THEN other.seen_on END) AS same_days')
            ->selectRaw('MAX(other.seen_on) AS last_seen_on')
            ->groupBy('other.user_id', 'other.ip_address')
            ->get();
    }

    /**
     * Other users who paid from a number $user has (now or paid from
     * before), or who now hold a number $user paid from, keyed by user ID.
     *
     * @return Collection<string, Collection<int, string>>
     */
    private function sharedMpesaNumbers(User $user): Collection
    {
        $variants = MPESATransaction::query()
            ->where('user_id', $user->id)
            ->pluck('sender_phone_number')
            ->push($user->phone)
            ->map(fn (?string $phone) => $this->subscriberNumber($phone))
            ->filter()
            ->unique()
            ->flatMap(fn (string $number) => ["0{$number}", "254{$number}", "+254{$number}"])
            ->values();

        if ($variants->isEmpty()) {
            return collect();
        }

        $payers = MPESATransaction::query()
            ->whereIn('sender_phone_number', $variants)
            ->whereNotNull('user_id')
            ->where('user_id', '<>', $user->id)
            ->get(['user_id', 'sender_phone_number'])
            ->map(fn (MPESATransaction $transaction) => [
                'user_id' => $transaction->user_id,
                'number' => '0'.$this->subscriberNumber($transaction->sender_phone_number),
            ]);

        $holders = User::query()
            ->whereKeyNot($user->id)
            ->whereIn('phone', $variants)
            ->get(['id', 'phone'])
            ->map(fn (User $holder) => [
                'user_id' => $holder->id,
                'number' => '0'.$this->subscriberNumber($holder->phone),
            ]);

        return $payers
            ->concat($holders)
            ->groupBy('user_id')
            ->map(fn (Collection $rows) => $rows
                ->pluck('number')
                ->unique()
                ->values());
    }

    /**
     * The last 9 digits of a Kenyan number, the part every format shares
     * ("0712345678", "254712345678" and "+254712345678"), or null.
     */
    private function subscriberNumber(?string $phone): ?string
    {
        $digits = Str::of((string) $phone)
            ->replaceMatches('/\D/', '');

        return $digits->length() >= 9
            ? (string) $digits->substr(-9)
            : null;
    }
}
