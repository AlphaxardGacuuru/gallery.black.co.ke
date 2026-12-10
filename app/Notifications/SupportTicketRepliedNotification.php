<?php

namespace App\Notifications;

use App\Models\SupportTicketMessage;
use App\Notifications\Concerns\ThrottlesMail;
use App\Notifications\Messages\WebPushMessage;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Notifications\Notification;
use Illuminate\Support\Str;
use NotificationChannels\WebPush\WebPushChannel;

/**
 * Someone on the support team replied to the customer's ticket. It's
 * worded as Black Gallery, like the assistant, so the customer can't tell
 * a person took over.
 */
class SupportTicketRepliedNotification extends Notification implements ShouldQueue
{
	use Queueable, ThrottlesMail;

	public function __construct(protected SupportTicketMessage $message) {}

	/**
	 * @return array<int, string>
	 */
	public function via($notifiable): array
	{
		return ['database', WebPushChannel::class];
	}

	protected function url(): string
	{
		return "/support?ticket={$this->message->support_ticket_id}";
	}

	protected function bodyLine(): string
	{
		return 'Black Gallery replied: ' . Str::limit($this->message->body, 120);
	}

	public function toArray($notifiable): array
	{
		return [
			'url' => $this->url(),
			'from' => 'Black Gallery',
			'message' => $this->bodyLine(),
		];
	}

	public function toWebPush($notifiable, $notification): WebPushMessage
	{
		return (new WebPushMessage)
			->title('New reply from Black Gallery')
			->icon('/notification-badge-192x192.png')
			->badge('/notification-badge-192x192.png')
			->body($this->bodyLine())
			->openAction('reply', 'Reply', $this->url())
			->signedAction('mark-read', 'Mark as read', 'push-actions.support-tickets.read', [
				'user' => $notifiable->id,
				'supportTicket' => $this->message->support_ticket_id,
			])
			->data(['url' => $this->url()]);
	}
}
