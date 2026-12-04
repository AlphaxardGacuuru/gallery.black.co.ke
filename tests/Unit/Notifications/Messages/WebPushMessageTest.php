<?php

namespace Tests\Unit\Notifications\Messages;

use App\Notifications\Messages\WebPushMessage;
use PHPUnit\Framework\Attributes\Test;
use Tests\TestCase;

class WebPushMessageTest extends TestCase
{
    #[Test]
    public function it_sends_pushes_as_high_urgency_by_default(): void
    {
        $this->assertSame(['urgency' => 'high'], (new WebPushMessage)
            ->getOptions());
    }

    #[Test]
    public function a_notification_can_override_the_urgency_and_add_options(): void
    {
        $this->assertSame(['urgency' => 'low', 'TTL' => 60], (new WebPushMessage)
            ->options(['urgency' => 'low', 'TTL' => 60])
            ->getOptions());
    }
}
