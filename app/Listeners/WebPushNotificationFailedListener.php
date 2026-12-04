<?php

namespace App\Listeners;

use Illuminate\Support\Facades\Log;
use NotificationChannels\WebPush\Events\NotificationFailed;

/**
 * A push the push service refused is otherwise dropped without a trace.
 * An expired subscription has already been deleted by the time this runs,
 * and the device saves a new one the next time the app opens.
 */
class WebPushNotificationFailedListener
{
    public function handle(NotificationFailed $event): void
    {
        Log::warning('Web push failed', [
            'subscribable_id' => $event->subscription->subscribable_id,
            'push_service' => parse_url($event->report->getEndpoint(), PHP_URL_HOST),
            'status' => $event->report->getResponse()?->getStatusCode(),
            'reason' => $event->report->getReason(),
            'expired' => $event->report->isSubscriptionExpired(),
        ]);
    }
}
