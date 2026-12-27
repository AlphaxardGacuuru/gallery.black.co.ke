<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Tests\TestCase;

class TwoFactorChallengeTest extends TestCase
{
    use RefreshDatabase;

    public function test_two_factor_challenge_can_be_rendered(): void
    {
        $this->get(route('two-factor.login'))
            ->assertOk();
    }

    public function test_a_valid_code_signs_the_user_in(): void
    {
        $user = $this->userWaitingForCode();

        $this->postJson('/two-factor-challenge', [
            'pending_token' => 'pending-token',
            'code' => $user->makeTwoFactorCode(),
        ])
            ->assertOk()
            ->assertJson(['message' => 'Logged in']);

        $this->assertCount(1, $user->tokens()->get());
        $this->assertNull(Cache::get('2fa_pending:pending-token'));
    }

    public function test_a_wrong_code_is_rejected(): void
    {
        $user = $this->userWaitingForCode();

        $this->postJson('/two-factor-challenge', [
            'pending_token' => 'pending-token',
            'code' => 'wrong-code',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('code');

        $this->assertCount(0, $user->tokens()->get());
    }

    public function test_an_unknown_or_expired_pending_token_is_rejected(): void
    {
        $this->postJson('/two-factor-challenge', [
            'pending_token' => 'not-a-real-token',
            'code' => '123456',
        ])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('pending_token');
    }

    /** A user with two-factor on who has got past the password step. */
    private function userWaitingForCode(): User
    {
        $user = User::factory()->create();
        $user->createTwoFactorAuth();
        $user->enableTwoFactorAuth();

        Cache::put('2fa_pending:pending-token', $user->id, now()->addMinutes(5));

        return $user;
    }
}
