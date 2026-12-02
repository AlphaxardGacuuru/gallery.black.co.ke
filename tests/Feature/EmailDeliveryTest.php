<?php

namespace Tests\Feature;

use App\Enums\EmailNotificationCategory;
use App\Jobs\ProcessMailgunEventJob;
use App\Models\EmailLog;
use App\Models\User;
use App\Notifications\ReferralSignupNotification;
use App\Notifications\WelcomeNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Str;
use Tests\TestCase;

class EmailDeliveryTest extends TestCase
{
    use RefreshDatabase;

    private const SIGNING_KEY = 'test-signing-key';

    protected function setUp(): void
    {
        parent::setUp();

        config(['services.mailgun.webhook_signing_key' => self::SIGNING_KEY]);
    }

    /**
     * @param  array<string, mixed>  $eventData
     * @return array<string, mixed>
     */
    private function signed(array $eventData, ?int $timestamp = null): array
    {
        $timestamp ??= now()->timestamp;
        $token = Str::random(50);

        return [
            'signature' => [
                'timestamp' => (string) $timestamp,
                'token' => $token,
                'signature' => hash_hmac('sha256', $timestamp.$token, self::SIGNING_KEY),
            ],
            'event-data' => $eventData,
        ];
    }

    /**
     * @param  array<string, mixed>  $extra
     */
    private function webhook(EmailLog $log, string $event, array $extra = []): void
    {
        $this->postJson('/api/webhooks/mailgun', $this->signed([
            'event' => $event,
            'recipient' => $log->recipient,
            'message' => ['headers' => ['message-id' => $log->message_id]],
            ...$extra,
        ]))
            ->assertOk();
    }

    /**
     * @return array<string, mixed>
     */
    private function failure(string $severity, string $message, int $code = 550, string $reason = 'bounce'): array
    {
        return [
            'severity' => $severity,
            'reason' => $reason,
            'delivery-status' => ['code' => $code, 'message' => $message],
        ];
    }

    public function test_sent_emails_are_logged_with_their_type(): void
    {
        $user = User::factory()->create();

        $user->notify(new ReferralSignupNotification(User::factory()->create()));

        $log = EmailLog::query()->sole();
        $this->assertSame('ReferralSignupNotification', $log->notification_type);
        $this->assertSame(EmailNotificationCategory::REFERRAL_SIGNED_UP, $log->category);
        $this->assertSame($user->id, $log->user_id);
        $this->assertSame(Str::lower($user->email), $log->recipient);
        $this->assertSame(EmailLog::STATUS_SENT, $log->status);
        $this->assertNotEmpty($log->message_id);
        $this->assertStringNotContainsString('<', $log->message_id);
    }

    public function test_a_bad_signature_is_rejected(): void
    {
        Queue::fake();
        $payload = $this->signed(['event' => 'delivered']);
        $payload['signature']['signature'] = 'forged';

        $this->postJson('/api/webhooks/mailgun', $payload)
            ->assertStatus(406);

        $this->postJson('/api/webhooks/mailgun', $this->signed(['event' => 'delivered'], now()->subDay()->timestamp))
            ->assertStatus(406);

        Queue::assertNothingPushed();
    }

    public function test_a_replayed_webhook_is_only_applied_once(): void
    {
        Queue::fake();
        $payload = $this->signed(['event' => 'delivered']);

        $this->postJson('/api/webhooks/mailgun', $payload)->assertOk();
        $this->postJson('/api/webhooks/mailgun', $payload)->assertOk();

        Queue::assertPushed(ProcessMailgunEventJob::class, 1);
    }

    public function test_delivered_emails_are_marked_delivered_and_not_moved_back(): void
    {
        $log = EmailLog::factory()->create();

        $this->webhook($log, 'delivered');
        $this->webhook($log, 'failed', $this->failure('temporary', '4.2.2 The recipient\'s inbox is out of storage space.', 452));

        $this->assertSame(EmailLog::STATUS_DELIVERED, $log->fresh()->status);
    }

    public function test_a_hard_bounce_stops_all_email_until_the_address_changes(): void
    {
        $log = EmailLog::factory()->create();
        $user = $log->user;

        $this->webhook($log, 'failed', $this->failure('permanent', '5.1.1 The email account that you tried to reach does not exist.'));

        $log->refresh();
        $this->assertSame(EmailLog::STATUS_FAILED, $log->status);
        $this->assertSame(EmailLog::FAILURE_BAD_ADDRESS, $log->failure_category);
        $this->assertSame('5.1.1', $log->failure_code);
        $this->assertFalse($user->fresh()->canReceiveEmail());

        $user->fresh()->notify(new WelcomeNotification);
        $this->assertSame(1, EmailLog::query()->count());

        $this->actingAs($user->fresh(), 'sanctum')
            ->getJson('/api/auth')
            ->assertJsonPath('data.emailUndeliverable', true);

        $this->actingAs($user->fresh(), 'sanctum')
            ->postJson('/settings/notifications/resume-email')
            ->assertOk();
        $this->assertTrue($user->fresh()->canReceiveEmail());
    }

    public function test_a_new_address_starts_emails_again(): void
    {
        $user = User::factory()->create();
        $user->forceFill(['email_undeliverable_at' => now()])->save();
        $this->assertFalse($user->fresh()->canReceiveEmail());

        $user->update(['email' => 'new-address@example.com']);

        $this->assertTrue($user->fresh()->canReceiveEmail());
    }

    public function test_gmail_throttling_us_never_touches_the_user(): void
    {
        $log = EmailLog::factory()->create();

        $this->webhook($log, 'failed', $this->failure(
            'permanent',
            '4.7.28 Gmail has detected an unusual rate of mail originating from your SPF domain [gallery.black.co.ke 35].',
            421,
            'old',
        ));

        $this->assertSame(EmailLog::FAILURE_SENDER_BLOCKED, $log->fresh()->failure_category);
        $this->assertTrue($log->user->fresh()->canReceiveEmail());
    }

    public function test_a_full_inbox_only_stops_email_after_repeated_strikes_over_a_week(): void
    {
        $user = User::factory()->create();
        $mailboxFull = $this->failure('temporary', '4.2.2 The recipient\'s inbox is out of storage space.', 452);
        $logs = collect([10, 3, 0])
            ->map(fn (int $daysAgo) => EmailLog::factory()->create([
                'user_id' => $user->id,
                'created_at' => now()->subDays($daysAgo),
            ]));

        $this->webhook($logs[0], 'failed', $mailboxFull);
        $this->webhook($logs[1], 'failed', $mailboxFull);
        $this->assertTrue($user->fresh()->canReceiveEmail());
        $this->assertSame(EmailLog::STATUS_DELAYED, $logs[1]->fresh()->status);

        $this->webhook($logs[2], 'failed', $mailboxFull);
        $this->assertFalse($user->fresh()->canReceiveEmail());
    }

    public function test_a_full_inbox_that_cleared_resets_the_strikes(): void
    {
        $user = User::factory()->create();
        $mailboxFull = $this->failure('temporary', '4.2.2 The recipient\'s inbox is out of storage space.', 452);
        $logs = collect([10, 5, 3, 0])
            ->map(fn (int $daysAgo) => EmailLog::factory()->create([
                'user_id' => $user->id,
                'created_at' => now()->subDays($daysAgo),
            ]));

        $this->webhook($logs[0], 'failed', $mailboxFull);
        $this->webhook($logs[1], 'delivered');
        $this->webhook($logs[2], 'failed', $mailboxFull);
        $this->webhook($logs[3], 'failed', $mailboxFull);

        $this->assertTrue($user->fresh()->canReceiveEmail());
    }

    public function test_a_spam_complaint_switches_off_that_kind_of_email(): void
    {
        $log = EmailLog::factory()->create(['category' => EmailNotificationCategory::PHOTO_LIKED]);

        $this->webhook($log, 'delivered');
        $this->webhook($log, 'complained');

        $user = $log->user->fresh();
        $this->assertSame(EmailLog::STATUS_COMPLAINED, $log->fresh()->status);
        $this->assertFalse($user->wantsEmail(EmailNotificationCategory::PHOTO_LIKED));
        $this->assertTrue($user->wantsEmail(EmailNotificationCategory::COMPETITION_WON));
        $this->assertTrue($user->canReceiveEmail());
    }

    public function test_a_bounce_for_an_old_address_leaves_the_user_alone(): void
    {
        $log = EmailLog::factory()->create();
        $log->user->update(['email' => 'changed@example.com']);

        $this->webhook($log, 'failed', $this->failure('permanent', '5.1.1 No such user'));

        $this->assertTrue($log->user->fresh()->canReceiveEmail());
    }

    public function test_admin_sees_totals_that_follow_the_filters(): void
    {
        EmailLog::factory()->create(['status' => EmailLog::STATUS_DELIVERED]);
        EmailLog::factory()->create(['status' => EmailLog::STATUS_DELIVERED, 'notification_type' => 'PhotoLikedNotification']);
        EmailLog::factory()->create([
            'status' => EmailLog::STATUS_FAILED,
            'failure_category' => EmailLog::FAILURE_SENDER_BLOCKED,
            'notification_type' => 'PhotoLikedNotification',
        ]);
        $admin = User::factory()->create(['email' => config('admin.email')]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/communications')
            ->assertOk()
            ->assertJsonPath('meta.totals.total', 3)
            ->assertJsonPath('meta.totals.delivered', 2)
            ->assertJsonPath('meta.failures.sender_blocked', 1)
            ->assertJsonPath('meta.senderBlockedLastDay', 1)
            ->assertJsonPath('meta.byType.0.type', 'PhotoLikedNotification');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/communications?type=PhotoLikedNotification&status=failed')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('meta.totals.total', 1)
            ->assertJsonPath('data.0.failureCategory', EmailLog::FAILURE_SENDER_BLOCKED);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/admin/communications')
            ->assertForbidden();
    }
}
