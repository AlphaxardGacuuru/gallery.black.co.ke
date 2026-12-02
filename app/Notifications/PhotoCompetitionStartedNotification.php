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

class PhotoCompetitionStartedNotification extends Notification implements HasEmailCategory, ShouldQueue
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
	public function via($notifiable): array
	{
		$channels = ['database', WebPushChannel::class];

		if ($notifiable->wantsEmail($this->emailCategory())) {
			array_unshift($channels, 'mail');
		}

		return $channels;
	}

	protected function tierSummary(): string
	{
		return implode(', ', PhotoCompetition::prizeTierLines());
	}

	public function toMail($notifiable): MailMessage
	{
		return (new MailMessage)
			->subject('This week\'s photo challenge is live')
			->greeting('Hello ' . $notifiable->name . ',')
			->line("Submit your best shot before {$this->competition->ends_at->format('l g:ia')} — here's what's up for grabs this week:")
			->lines(PhotoCompetition::prizeTierLines())
			->action('View the challenge', url('/'))
			->line('We\'ll be picking the winners soon — good luck!')
			->markdown('notifications::email', [
				'unsubscribeUrl' => $notifiable->unsubscribeUrlFor($this->emailCategory()),
			]);
	}

	public function toArray($notifiable): array
	{
		return [
			'url' => '/',
			'from' => 'Admin',
			'message' => "Submit your best shot before {$this->competition->ends_at->format('l g:ia')} — prizes: {$this->tierSummary()}.",
		];
	}

	public function toWebPush($notifiable, $notification): WebPushMessage
	{
		return (new WebPushMessage)
			->title('This week\'s photo challenge is live')
			->icon('/notification-badge-192x192.png')
			->badge('/notification-badge-192x192.png')
			->body(
				"Submit your best shot before {$this->competition->ends_at->format('l g:ia')} — prizes: {$this->tierSummary()}."
			)
			->openAction('submit', 'Submit a photo', '/photos/create')
			->openAction('leaderboard', 'Leaderboard', '/leaderboard')
			->data(['url' => '/']);
	}
}
