<?php

namespace Tests\Feature\Admin;

use App\Models\MPESATransaction;
use App\Models\User;
use App\Models\UserIpDay;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AdminRelatedAccountsTest extends TestCase
{
    use RefreshDatabase;

    private function usedIp(User $user, string $ip, string $day): void
    {
        UserIpDay::query()
            ->create(['user_id' => $user->id, 'ip_address' => $ip, 'seen_on' => $day]);
    }

    public function test_the_ip_a_user_browses_from_is_recorded_once_a_day(): void
    {
        $user = User::factory()->create();

        $this->actingAs($user, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '41.90.1.1'])
            ->getJson('/api/auth')
            ->assertOk();
        $this->actingAs($user, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '41.90.1.1'])
            ->getJson('/api/auth')
            ->assertOk();
        $this->actingAs($user, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '102.68.2.2'])
            ->getJson('/api/auth')
            ->assertOk();

        $this->assertEqualsCanonicalizing(
            ['41.90.1.1', '102.68.2.2'],
            $user->ipDays()
                ->pluck('ip_address')
                ->all()
        );

        $this->travel(1)->day();
        $this->actingAs($user, 'sanctum')
            ->withServerVariables(['REMOTE_ADDR' => '41.90.1.1'])
            ->getJson('/api/auth')
            ->assertOk();

        $this->assertSame(3, $user->ipDays()->count());
    }

    public function test_admins_see_accounts_sharing_an_ip_or_an_mpesa_number_strongest_first(): void
    {
        $admin = User::factory()->create(['email' => config('admin.email')]);
        $user = User::factory()->create(['phone' => '0712345678']);
        $sameWifi = User::factory()->create();
        $sameMobileIp = User::factory()->create();
        $tookOverNumber = User::factory()->create(['phone' => '0799000111']);
        $stranger = User::factory()->create();
        $seed = User::factory()->create(['is_seed' => true]);

        // The user paid from 0799000111 before moving to their current number.
        MPESATransaction::factory()
            ->create(['user_id' => $user->id, 'sender_phone_number' => '+254799000111']);

        $this->usedIp($user, '41.90.1.1', '2026-12-01');
        $this->usedIp($user, '41.90.1.1', '2026-12-02');
        $this->usedIp($sameWifi, '41.90.1.1', '2026-12-01');
        $this->usedIp($sameWifi, '41.90.1.1', '2026-12-02');
        $this->usedIp($user, '102.68.2.2', '2026-12-03');
        $this->usedIp($sameMobileIp, '102.68.2.2', '2026-11-20');
        $this->usedIp($seed, '41.90.1.1', '2026-12-01');
        $this->usedIp($stranger, '8.8.8.8', '2026-12-01');

        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/admin/users/{$user->id}/related")
            ->assertOk()
            ->assertJsonCount(3, 'data')
            ->assertJsonPath('data.0.id', $tookOverNumber->id)
            ->assertJsonPath('data.0.mpesaNumbers', ['0799000111'])
            ->assertJsonPath('data.1.id', $sameWifi->id)
            ->assertJsonPath('data.1.ips.0.ipAddress', '41.90.1.1')
            ->assertJsonPath('data.1.ips.0.days', 2)
            ->assertJsonPath('data.1.ips.0.sameDays', 2)
            ->assertJsonPath('data.2.id', $sameMobileIp->id)
            ->assertJsonPath('data.2.ips.0.sameDays', 0)
            ->assertJsonPath('data.2.ips.0.lastSeenOn', '2026-11-20');

        // And the other way round: the number's new holder sees who paid from it.
        $this->actingAs($admin, 'sanctum')
            ->getJson("/api/admin/users/{$tookOverNumber->id}/related")
            ->assertJsonPath('data.0.id', $user->id)
            ->assertJsonPath('data.0.mpesaNumbers', ['0799000111']);

        $this->actingAs($user, 'sanctum')
            ->getJson("/api/admin/users/{$user->id}/related")
            ->assertForbidden();
    }
}
