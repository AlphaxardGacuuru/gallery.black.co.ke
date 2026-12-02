<?php

namespace App\Http\Services;

use App\Jobs\ProcessMailgunEventJob;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;

/**
 * Checks that a webhook really came from Mailgun before queueing it.
 * Mailgun signs every request with the webhook signing key: an HMAC of the
 * timestamp and a one-off token.
 */
class MailgunWebhookService
{
    /**
     * Mailgun retries a failed webhook for up to 8 hours, so the window is
     * wider than that. A token can only be used once within it.
     */
    public const MAX_AGE_HOURS = 12;

    public function hasValidSignature(Request $request): bool
    {
        $key = (string) config('services.mailgun.webhook_signing_key');
        $timestamp = (string) $request->input('signature.timestamp');
        $token = (string) $request->input('signature.token');

        return $key !== ''
            && ctype_digit($timestamp)
            && abs(now()->timestamp - (int) $timestamp) <= self::MAX_AGE_HOURS * 3600
            && hash_equals(hash_hmac('sha256', $timestamp.$token, $key), (string) $request->input('signature.signature'));
    }

    /**
     * Queue the event unless this token was already seen, so a replayed
     * request can't be applied twice.
     */
    public function queue(Request $request): void
    {
        $firstUse = Cache::add(
            'mailgun-webhook-token:'.$request->input('signature.token'),
            true,
            now()->addHours(self::MAX_AGE_HOURS),
        );

        if ($firstUse && is_array($request->input('event-data'))) {
            ProcessMailgunEventJob::dispatch($request->input('event-data'));
        }
    }
}
