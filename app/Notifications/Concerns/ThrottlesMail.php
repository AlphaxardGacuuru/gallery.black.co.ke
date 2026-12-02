<?php

namespace App\Notifications\Concerns;

use Illuminate\Queue\Middleware\RateLimited;

/**
 * Spreads queued emails out to the 'mail' rate limit (see
 * AppServiceProvider), so a blast to every user doesn't hit Gmail all at
 * once and get our domain throttled (4.7.28).
 *
 * A rate-limited job is released and tried again, which counts as an
 * attempt, so retryUntil() replaces the worker's single try. One real
 * exception still fails the job, as before.
 */
trait ThrottlesMail
{
    public int $maxExceptions = 1;

    public int $backoff = 60;

    /**
     * @return array<int, object>
     */
    public function middleware(object $notifiable, string $channel): array
    {
        return $channel === 'mail'
            ? [new RateLimited('mail')]
            : [];
    }

    public function retryUntil(): \DateTimeInterface
    {
        return now()->addHours(12);
    }
}
