<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\URL;
use Tests\TestCase;

class EmailVerificationTest extends TestCase
{
    use RefreshDatabase;

    /**
     * The link VerifyEmail's notification puts in the email.
     */
    protected function verificationUrl(string $id, string $hash, int $minutes = 60): string
    {
        return URL::temporarySignedRoute(
            'verification.verify',
            now()->addMinutes($minutes),
            ['id' => $id, 'hash' => $hash],
        );
    }

    public function test_the_email_link_verifies_without_signing_in(): void
    {
        $user = User::factory()
            ->unverified()
            ->create();

        Event::fake();

        $this->get($this->verificationUrl($user->id, sha1($user->email)))
            ->assertRedirect('/email/verify?status=verified');

        Event::assertDispatched(Verified::class);
        $this->assertTrue($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_link_with_the_wrong_hash_does_not_verify(): void
    {
        $user = User::factory()
            ->unverified()
            ->create();

        Event::fake();

        $this->get($this->verificationUrl($user->id, sha1('wrong-email')))
            ->assertRedirect('/email/verify?status=invalid');

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_a_link_for_an_unknown_user_does_not_verify(): void
    {
        $user = User::factory()
            ->unverified()
            ->create();

        Event::fake();

        $this->get($this->verificationUrl('123', sha1($user->email)))
            ->assertRedirect('/email/verify?status=invalid');

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_an_expired_or_tampered_link_does_not_verify(): void
    {
        $user = User::factory()
            ->unverified()
            ->create();

        Event::fake();

        $this->get($this->verificationUrl($user->id, sha1($user->email), minutes: -1))
            ->assertRedirect('/email/verify?status=invalid');

        $this->get($this->verificationUrl($user->id, sha1($user->email)).'x')
            ->assertRedirect('/email/verify?status=invalid');

        Event::assertNotDispatched(Verified::class);
        $this->assertFalse($user->fresh()->hasVerifiedEmail());
    }

    public function test_opening_the_link_again_does_not_fire_the_event_twice(): void
    {
        $user = User::factory()->create();

        Event::fake();

        $this->get($this->verificationUrl($user->id, sha1($user->email)))
            ->assertRedirect('/email/verify?status=verified');

        Event::assertNotDispatched(Verified::class);
    }
}
