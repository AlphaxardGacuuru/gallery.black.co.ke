<?php

namespace App\Notifications;

use App\Enums\EmailNotificationCategory;
use App\Models\LeaderboardChallengeWinner;
use App\Notifications\Concerns\ThrottlesMail;
use App\Notifications\Contracts\HasEmailCategory;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;

class LeaderboardChallengeWonNotification extends Notification implements HasEmailCategory, ShouldQueue
{
    use Queueable, ThrottlesMail;

    public function __construct(protected LeaderboardChallengeWinner $winner) {}

    public function emailCategory(): EmailNotificationCategory
    {
        return EmailNotificationCategory::COMPETITION_WON;
    }

    /**
     * @return array<int, string>
     */
    public function via($notifiable): array
    {
        $channels = ['database', WebPushChannel::class];

        if ($notifiable->wantsEmail($this->emailCategory())) {
            array_unshift($channels, 'mail');
        }

        return $channels;
    }

    protected function monthName(): string
    {
        return $this->winner->month->format('F');
    }

    protected function subject(): string
    {
        return $this->winner->position === 1
            ? "You topped the {$this->monthName()} leaderboard! 🏆"
            : "You finished #{$this->winner->position} on the {$this->monthName()} leaderboard! 🎉";
    }

    protected function bodyLine(): string
    {
        return "You were #{$this->winner->position} on the leaderboard at the end of {$this->monthName()}. KES {$this->winner->prize_amount} is on its way to your M-Pesa.";
    }

    public function toMail($notifiable): MailMessage
    {
        return (new MailMessage)
            ->subject($this->subject())
            ->greeting('Congratulations '.$notifiable->name.'!')
            ->line($this->bodyLine())
            ->action('See the leaderboard', url('/leaderboard'))
            ->line('Keep entering the weekly challenges to stay at the top next month. Good luck!')
            ->markdown('notifications::email', [
                'unsubscribeUrl' => $notifiable->unsubscribeUrlFor($this->emailCategory()),
            ]);
    }

    public function toArray($notifiable): array
    {
        return [
            'url' => '/leaderboard',
            'from' => 'Admin',
            'message' => $this->bodyLine(),
        ];
    }

    public function toWebPush($notifiable, $notification): WebPushMessage
    {
        return (new WebPushMessage)
            ->title($this->subject())
            ->icon('/notification-badge-192x192.png')
            ->badge('/notification-badge-192x192.png')
            ->body($this->bodyLine())
            ->openAction('leaderboard', 'See the leaderboard', '/leaderboard')
            ->data(['url' => '/leaderboard']);
    }
}
