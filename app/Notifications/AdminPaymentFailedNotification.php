<?php

namespace App\Notifications;

use App\Notifications\Concerns\ThrottlesMail;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;

/**
 * An operational alert to the admin account: a payout or wallet top-up
 * sent from the queue didn't go through. The admin page only said it was
 * queued, so this is where they learn why it didn't happen.
 */
class AdminPaymentFailedNotification extends Notification implements ShouldQueue
{
    use Queueable, ThrottlesMail;

    public function __construct(
        protected string $reason,
        protected string $url,
    ) {}

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        return ['mail', 'database', WebPushChannel::class];
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject('A Kopokopo payment didn\'t go through')
            ->greeting('Hello '.$notifiable->name.',')
            ->line($this->reason)
            ->line('Check the payouts page before trying again.')
            ->action('Open payouts', url($this->url));
    }

    public function toArray($notifiable): array
    {
        return [
            'url' => $this->url,
            'from' => 'Payouts',
            'message' => $this->reason,
        ];
    }

    public function toWebPush($notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title('Payment didn\'t go through')
            ->icon('/notification-badge-192x192.png')
            ->badge('/notification-badge-192x192.png')
            ->body($this->reason)
            ->openAction('open', 'Open', $this->url)
            ->data(['url' => $this->url]);
    }
}
