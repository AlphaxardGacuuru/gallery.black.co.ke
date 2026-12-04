<?php

namespace Tests\Feature\Listeners;

use App\Models\User;
use App\Notifications\Messages\WebPushMessage;
use GuzzleHttp\Psr7\Request;
use GuzzleHttp\Psr7\Response;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Log;
use Minishlink\WebPush\MessageSentReport;
use NotificationChannels\WebPush\Events\NotificationFailed;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WebPushNotificationFailedListenerTest extends TestCase
{
    use RefreshDatabase;

    #[Test]
    public function it_logs_a_push_the_push_service_refused(): void
    {
        Log::spy();

        $endpoint = 'https://fcm.googleapis.com/fcm/send/abc';
        $subscription = User::factory()
            ->create()
            ->updatePushSubscription($endpoint, 'key', 'token');

        event(new NotificationFailed(
            new MessageSentReport(new Request('POST', $endpoint), new Response(403), false, 'Forbidden'),
            $subscription,
            new WebPushMessage,
        ));

        Log::shouldHaveReceived('warning')
            ->once()
            ->with('Web push failed', [
                'subscribable_id' => $subscription->subscribable_id,
                'push_service' => 'fcm.googleapis.com',
                'status' => 403,
                'reason' => 'Forbidden',
                'expired' => false,
            ]);
    }
}
