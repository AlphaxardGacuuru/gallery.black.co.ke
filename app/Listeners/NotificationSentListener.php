<?php

namespace App\Listeners;

use App\Models\EmailLog;
use App\Models\User;
use App\Notifications\Contracts\HasEmailCategory;
use Illuminate\Mail\SentMessage;
use Illuminate\Notifications\Events\NotificationSent;
use Illuminate\Support\Str;

/**
 * Every email the app sends is a notification, so they're all logged
 * here, and Mailgun's webhooks later fill in what happened to them.
 */
class NotificationSentListener
{
    public function handle(NotificationSent $event): void
    {
        if ($event->channel !== 'mail' || ! $event->response instanceof SentMessage) {
            return;
        }

        $this->logEmail($event, $event->response);
    }

    /**
     * Mailgun's API returns its message ID in angle brackets, while its
     * webhooks send it without, so it's stored without.
     */
    private function logEmail(NotificationSent $event, SentMessage $sent): void
    {
        EmailLog::query()->create([
            'user_id' => $event->notifiable instanceof User ? $event->notifiable->id : null,
            'recipient' => Str::lower(collect($sent->getEnvelope()->getRecipients())
                ->first()
                ?->getAddress() ?? ''),
            'subject' => $sent->getOriginalMessage()->getSubject(),
            'notification_type' => class_basename($event->notification),
            'category' => $event->notification instanceof HasEmailCategory
                ? $event->notification->emailCategory()
                : null,
            'message_id' => Str::of($sent->getMessageId())
                ->trim('<>')
                ->toString() ?: null,
        ]);
    }
}
