<?php

namespace Tests\Feature\Auth;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TermsAcceptanceTest extends TestCase
{
    use RefreshDatabase;

    public function test_existing_users_who_never_accepted_must_accept_the_terms(): void
    {
        $user = User::factory()->create(['terms_accepted_at' => null]);

        $this->actingAs($user, 'sanctum')
            ->getJson('/api/auth')
            ->assertOk()
            ->assertJsonPath('data.mustAcceptTerms', true);
    }

    public function test_users_who_accepted_before_the_terms_changed_must_accept_again(): void
    {
        config(['legal.terms_updated_at' => '2026-12-13']);

        $user = User::factory()->create(['terms_accepted_at' => '2026-12-01 10:00:00']);

        $this->assertFalse($user->hasAcceptedCurrentTerms());
    }

    public function test_users_can_accept_the_current_terms(): void
    {
        $user = User::factory()->create(['terms_accepted_at' => null]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/terms/accept', ['terms' => true])
            ->assertOk()
            ->assertJsonPath('data.mustAcceptTerms', false);

        $this->assertTrue($user->fresh()->hasAcceptedCurrentTerms());
    }

    public function test_accepting_requires_the_terms_box(): void
    {
        $user = User::factory()->create(['terms_accepted_at' => null]);

        $this->actingAs($user, 'sanctum')
            ->postJson('/api/terms/accept')
            ->assertUnprocessable()
            ->assertJsonValidationErrors(['terms']);

        $this->assertNull($user->fresh()->terms_accepted_at);
    }

    public function test_guests_cannot_accept_the_terms(): void
    {
        $this->postJson('/api/terms/accept', ['terms' => true])
            ->assertUnauthorized();
    }
}
