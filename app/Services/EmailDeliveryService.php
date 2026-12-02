<?php

namespace App\Services;

use App\Models\EmailLog;
use App\Models\User;
use Illuminate\Support\Arr;
use Illuminate\Support\Str;

/**
 * Applies a Mailgun webhook event to the email it's about, and acts on
 * what it says about the recipient: a bad address stops all email to it, a
 * full inbox does after repeated strikes, and a spam complaint switches off
 * that kind of email. Failures that are our domain's fault (like Gmail
 * throttling us) never touch the user.
 */
class EmailDeliveryService
{
    /**
     * Enhanced status codes (RFC 3463) that mean the mailbox or its domain
     * is gone: no such user, disabled mailbox, dead domain.
     */
    private const BAD_ADDRESS_CODES = ['5.1.', '5.2.1', '5.4.', '5.5.'];

    /**
     * Plain SMTP codes that mean the same, for servers that don't send an
     * enhanced code.
     */
    private const BAD_ADDRESS_SMTP_CODES = [550, 551, 553];

    /**
     * @param  array<string, mixed>  $eventData  Mailgun's "event-data"
     */
    public function handle(array $eventData): void
    {
        $event = Arr::get($eventData, 'event');

        if (! in_array($event, ['delivered', 'failed', 'complained'], true)) {
            return;
        }

        $log = $this->findLog($eventData);
        $recipient = Str::lower((string) (Arr::get($eventData, 'recipient') ?? $log?->recipient));

        match ($event) {
            'delivered' => $this->delivered($log),
            'failed' => $this->failed($log, $recipient, $eventData),
            'complained' => $this->complained($log, $recipient),
        };
    }

    /**
     * Sort a failure into one of EmailLog's FAILURE_* categories from its
     * enhanced status code, falling back to Mailgun's reason and the plain
     * SMTP code.
     */
    public function classify(?string $reason, ?string $severity, ?string $enhancedCode, ?int $smtpCode): string
    {
        $code = (string) $enhancedCode;

        return match (true) {
            $reason === 'suppress-bounce' => EmailLog::FAILURE_BAD_ADDRESS,
            Str::startsWith((string) $reason, 'suppress-') => EmailLog::FAILURE_SUPPRESSED,
            in_array($code, ['4.2.2', '5.2.2'], true) => EmailLog::FAILURE_MAILBOX_FULL,
            Str::startsWith($code, ['4.7.', '5.7.']) => EmailLog::FAILURE_SENDER_BLOCKED,
            Str::startsWith($code, self::BAD_ADDRESS_CODES) => EmailLog::FAILURE_BAD_ADDRESS,
            $code === '' && $severity === 'permanent' && in_array($smtpCode, self::BAD_ADDRESS_SMTP_CODES, true) => EmailLog::FAILURE_BAD_ADDRESS,
            Str::startsWith($code, '4.') || $severity === 'temporary' => EmailLog::FAILURE_TEMPORARY,
            default => EmailLog::FAILURE_OTHER,
        };
    }

    /**
     * @param  array<string, mixed>  $eventData
     */
    private function findLog(array $eventData): ?EmailLog
    {
        $messageId = Str::of((string) Arr::get($eventData, 'message.headers.message-id'))
            ->trim('<>')
            ->toString();

        return $messageId === ''
            ? null
            : EmailLog::query()
                ->where('message_id', $messageId)
                ->first();
    }

    private function delivered(?EmailLog $log): void
    {
        $this->moveTo($log, EmailLog::STATUS_DELIVERED, ['delivered_at' => now()]);
    }

    /**
     * @param  array<string, mixed>  $eventData
     */
    private function failed(?EmailLog $log, string $recipient, array $eventData): void
    {
        $severity = Arr::get($eventData, 'severity');
        $status = Arr::get($eventData, 'delivery-status', []);
        $message = Str::of(collect([Arr::get($status, 'message'), Arr::get($status, 'description')])
            ->filter()
            ->unique()
            ->implode(' '))
            ->squish()
            ->toString();
        $enhancedCode = Arr::get($status, 'enhanced-code')
            ?: Str::match('/\b([245]\.\d{1,3}\.\d{1,3})\b/', $message)
            ?: null;
        $category = $this->classify(
            Arr::get($eventData, 'reason'),
            $severity,
            $enhancedCode,
            is_numeric(Arr::get($status, 'code')) ? (int) Arr::get($status, 'code') : null,
        );
        $permanent = $severity === 'permanent';

        $this->moveTo($log, $permanent ? EmailLog::STATUS_FAILED : EmailLog::STATUS_DELAYED, [
            'failure_category' => $category,
            'failure_code' => $enhancedCode ?? Arr::get($status, 'code'),
            'failure_message' => $message ?: Arr::get($eventData, 'reason'),
            ...($permanent ? ['failed_at' => now()] : []),
        ]);

        match (true) {
            $permanent && $category === EmailLog::FAILURE_BAD_ADDRESS => $this->markUndeliverable($log, $recipient, 'The address doesn\'t exist or no longer accepts email.'),
            $category === EmailLog::FAILURE_MAILBOX_FULL && $this->mailboxStayedFull($recipient) => $this->markUndeliverable($log, $recipient, 'The inbox has been full for over a week.'),
            default => null,
        };
    }

    /**
     * Mailgun adds the address to its complaints list, so the email has to
     * be turned off on our side too, where the user can turn it back on.
     */
    private function complained(?EmailLog $log, string $recipient): void
    {
        $this->moveTo($log, EmailLog::STATUS_COMPLAINED, ['complained_at' => now()]);

        if ($log?->category) {
            $this->recipientUser($log, $recipient)
                ?->turnOffEmail($log->category);
        }
    }

    /**
     * @param  array<string, mixed>  $attributes
     */
    private function moveTo(?EmailLog $log, string $status, array $attributes): void
    {
        if ($log?->canMoveTo($status)) {
            $log->update(['status' => $status, ...$attributes]);
        }
    }

    /**
     * MAILBOX_FULL_STRIKES full-inbox failures on different emails, the
     * first at least MAILBOX_FULL_SPAN_DAYS ago, with nothing delivered
     * since the first.
     */
    private function mailboxStayedFull(string $recipient): bool
    {
        $strikes = EmailLog::query()
            ->where('recipient', $recipient)
            ->where('failure_category', EmailLog::FAILURE_MAILBOX_FULL)
            ->whereIn('status', [EmailLog::STATUS_DELAYED, EmailLog::STATUS_FAILED])
            ->where('created_at', '>=', now()->subDays(EmailLog::MAILBOX_FULL_WINDOW_DAYS))
            ->get(['created_at']);
        $firstStrikeAt = $strikes->min('created_at');

        return $strikes->count() >= EmailLog::MAILBOX_FULL_STRIKES
            && $firstStrikeAt->lte(now()->subDays(EmailLog::MAILBOX_FULL_SPAN_DAYS))
            && EmailLog::query()
                ->where('recipient', $recipient)
                ->where('status', EmailLog::STATUS_DELIVERED)
                ->where('delivered_at', '>', $firstStrikeAt)
                ->doesntExist();
    }

    private function markUndeliverable(?EmailLog $log, string $recipient, string $reason): void
    {
        $user = $this->recipientUser($log, $recipient);

        if ($user?->canReceiveEmail()) {
            $user->forceFill([
                'email_undeliverable_at' => now(),
                'email_undeliverable_reason' => $reason,
            ])->save();
        }
    }

    /**
     * Only while it's still their address: someone who has since changed
     * it shouldn't be marked by the old one bouncing.
     */
    private function recipientUser(?EmailLog $log, string $recipient): ?User
    {
        $user = $log?->user ?? User::query()
            ->where('email', $recipient)
            ->first();

        return $user && Str::lower($user->email) === $recipient
            ? $user
            : null;
    }
}
