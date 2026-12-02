<?php

namespace App\Http\Services;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Collection;

class EmailLogService extends Service
{
    /**
     * The emails matching the admin page's filters. Totals and breakdowns
     * are built from the same query, so they follow the filters too.
     *
     * @param  array{search?: ?string, status?: ?string, type?: ?string, failure?: ?string, days: int}  $filters
     */
    public function query(array $filters): Builder
    {
        $search = $filters['search'] ?? null;

        return EmailLog::query()
            ->where('created_at', '>=', now()->subDays($filters['days'])->startOfDay())
            ->when($search, function (Builder $query) use ($search) {
                $query->where(function (Builder $query) use ($search) {
                    $query->where('recipient', 'like', "%{$search}%")
                        ->orWhere('subject', 'like', "%{$search}%")
                        ->orWhereHas('user', fn (Builder $user) => $user->search($search));
                });
            })
            ->when($filters['status'] ?? null, fn (Builder $query, string $status) => $query->where('status', $status))
            ->when($filters['type'] ?? null, fn (Builder $query, string $type) => $query->where('notification_type', $type))
            ->when($filters['failure'] ?? null, fn (Builder $query, string $failure) => $query->where('failure_category', $failure));
    }

    public function paginate(Builder $query, int $perPage): LengthAwarePaginator
    {
        return $query->clone()
            ->with('user:id,name,email,avatar')
            ->latest()
            ->paginate($perPage);
    }

    /**
     * @return array<string, int>
     */
    public function totals(Builder $query): array
    {
        $counts = $query->clone()
            ->toBase()
            ->selectRaw('status, COUNT(*) as count')
            ->groupBy('status')
            ->pluck('count', 'status');

        return collect(EmailLog::STATUSES)
            ->mapWithKeys(fn (string $status) => [$status => (int) ($counts[$status] ?? 0)])
            ->put('total', (int) $counts->sum())
            ->all();
    }

    /**
     * Failed and delayed emails by cause, so "Gmail is throttling us"
     * doesn't read as "lots of bad addresses".
     *
     * @return array<string, int>
     */
    public function failures(Builder $query): array
    {
        $counts = $query->clone()
            ->toBase()
            ->whereNotNull('failure_category')
            ->whereIn('status', [EmailLog::STATUS_FAILED, EmailLog::STATUS_DELAYED])
            ->selectRaw('failure_category, COUNT(*) as count')
            ->groupBy('failure_category')
            ->pluck('count', 'failure_category');

        return collect(EmailLog::FAILURE_CATEGORIES)
            ->mapWithKeys(fn (string $category) => [$category => (int) ($counts[$category] ?? 0)])
            ->all();
    }

    /**
     * @return Collection<int, array{type: string, total: int, delivered: int, failed: int, complained: int}>
     */
    public function byType(Builder $query): Collection
    {
        return $query->clone()
            ->toBase()
            ->selectRaw('notification_type, COUNT(*) as total')
            ->selectRaw('SUM(status = ?) as delivered', [EmailLog::STATUS_DELIVERED])
            ->selectRaw('SUM(status = ?) as failed', [EmailLog::STATUS_FAILED])
            ->selectRaw('SUM(status = ?) as complained', [EmailLog::STATUS_COMPLAINED])
            ->groupBy('notification_type')
            ->orderByDesc('total')
            ->get()
            ->map(fn (object $row) => [
                'type' => $row->notification_type,
                'total' => (int) $row->total,
                'delivered' => (int) $row->delivered,
                'failed' => (int) $row->failed,
                'complained' => (int) $row->complained,
            ]);
    }

    /**
     * Every notification type ever logged, for the type filter.
     *
     * @return Collection<int, string>
     */
    public function types(): Collection
    {
        return EmailLog::query()
            ->distinct()
            ->orderBy('notification_type')
            ->pluck('notification_type');
    }

    /**
     * Gmail and others refusing our domain in the last day: a sign to slow
     * down or check SPF/DKIM/DMARC.
     */
    public function senderBlockedLastDay(): int
    {
        return EmailLog::query()
            ->where('failure_category', EmailLog::FAILURE_SENDER_BLOCKED)
            ->where('updated_at', '>=', now()->subDay())
            ->count();
    }

    public function undeliverableUsers(): int
    {
        return User::query()
            ->whereNotNull('email_undeliverable_at')
            ->count();
    }
}
