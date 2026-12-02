<?php

namespace App\Listeners;

use App\Models\User;
use Illuminate\Auth\Notifications\ResetPassword;
use Illuminate\Auth\Notifications\VerifyEmail;
use Illuminate\Notifications\Events\NotificationSending;

/**
 * Laravel asks this before every notification goes out on a channel, and
 * returning false skips that channel.
 */
class NotificationSendingListener
{
    /**
     * Sign-in emails still go out, so a wrongly marked address can't lock
     * someone out.
     */
    private const ALWAYS_EMAILED = [
        ResetPassword::class,
        VerifyEmail::class,
    ];

    public function handle(NotificationSending $event): ?bool
    {
        return $this->skipsUndeliverableEmail($event)
            ? false
            : null;
    }

    /**
     * An address Mailgun reported as bad would only bounce again, and every
     * bounce hurts our sending reputation.
     */
    private function skipsUndeliverableEmail(NotificationSending $event): bool
    {
        return $event->channel === 'mail'
            && $event->notifiable instanceof User
            && ! $event->notifiable->canReceiveEmail()
            && ! in_array($event->notification::class, self::ALWAYS_EMAILED, true);
    }
}
