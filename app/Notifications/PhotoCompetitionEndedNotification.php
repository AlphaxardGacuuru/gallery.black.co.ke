<?php

namespace App\Notifications;

use App\Enums\EmailNotificationCategory;
use App\Models\PhotoCompetition;
use App\Notifications\Concerns\ThrottlesMail;
use App\Notifications\Contracts\HasEmailCategory;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Messages\MailMessage;
use Illuminate\Notifications\Notification;
use NotificationChannels\WebPush\WebPushChannel;

class PhotoCompetitionEndedNotification extends Notification implements HasEmailCategory, ShouldQueue
{
	use Queueable, ThrottlesMail;

	public function __construct(protected PhotoCompetition $competition) {}

	public function emailCategory(): EmailNotificationCategory
	{
		return EmailNotificationCategory::COMPETITION_STARTED;
	}

	/**
	 * @return array<int, string>
	 */
	public function via(mixed $notifiable): array
	{
		$channels = ['database', WebPushChannel::class];

		if ($notifiable->wantsEmail($this->emailCategory())) {
			array_unshift($channels, 'mail');
		}

		return $channels;
	}

	public function toMail(mixed $notifiable): MailMessage
	{
		return (new MailMessage)
			->subject('This week\'s challenge has ended')
			->greeting('Hello ' . $notifiable->name . ',')
			->line('This week\'s photo challenge has closed and the results are in.')
			->action('See the results', url('/discover'))
			->line('Thanks for entering — a new challenge opens soon!')
			->markdown('notifications::email', [
				'unsubscribeUrl' => $notifiable->unsubscribeUrlFor($this->emailCategory()),
			]);
	}

	public function toArray(mixed $notifiable): array
	{
		return [
			'url' => '/discover',
			'from' => 'Admin',
			'message' => 'This week\'s photo challenge has closed and the results are in.',
		];
	}

	public function toWebPush(mixed $notifiable, mixed $notification): WebPushMessage
	{
		return (new WebPushMessage)
			->title('This week\'s challenge has ended')
			->icon('/notification-badge-192x192.png')
			->badge('/notification-badge-192x192.png')
			->body('This week\'s photo challenge has closed — see who won.')
			->openAction('leaderboard', 'See the leaderboard', '/leaderboard')
			->data(['url' => '/discover']);
	}
}
