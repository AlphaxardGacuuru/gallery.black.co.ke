<?php

namespace Tests\Feature;

use App\Events\KopokopoTransferInitiated;
use App\Http\Services\KopokopoTransferService;
use App\Models\LeaderboardChallengeWinner;
use App\Models\Photo;
use App\Models\PhotoCompetition;
use App\Models\PhotoCompetitionWinner;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\LeaderboardChallengeWonNotification;
use App\Services\LeaderboardChallengeService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class LeaderboardChallengeTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();

        $this->travelTo(now()->setDate(2026, 11, 20)->setTime(12, 0));
    }

    private function setPrizes(array $tiers): void
    {
        Setting::query()
            ->updateOrCreate(['key' => LeaderboardChallengeService::SETTING_PRIZE_TIERS], ['value' => $tiers]);
    }

    private function competition(string $endsAt, string $status = PhotoCompetition::STATUS_ENDED): PhotoCompetition
    {
        return PhotoCompetition::factory()->create([
            'status' => $status,
            'starts_at' => now()->parse($endsAt)->subDays(4),
            'ends_at' => now()->parse($endsAt),
        ]);
    }

    private function place(User $user, int $position): void
    {
        $competition = $this->competition('2026-10-30 23:59');

        PhotoCompetitionWinner::factory()->create([
            'competition_id' => $competition->id,
            'user_id' => $user->id,
            'photo_id' => Photo::factory()->create(['user_id' => $user->id, 'competition_id' => $competition->id])->id,
            'position' => $position,
        ]);
    }

    public function test_the_top_of_the_leaderboard_wins_once_the_months_challenges_have_ended(): void
    {
        Notification::fake();
        $this->setPrizes([1000, 500, 200]);
        $twoWins = User::factory()->create();
        $seed = User::factory()->create(['is_seed' => true]);
        $oneWin = User::factory()->create();
        $neverPlaced = User::factory()->create();
        $this->place($twoWins, 1);
        $this->place($twoWins, 1);
        $this->place($seed, 1);
        $this->place($seed, 2);
        $this->place($oneWin, 1);
        Photo::factory()->create(['user_id' => $neverPlaced->id, 'competition_id' => $this->competition('2026-10-30 23:59')->id]);
        $finalWeek = $this->competition('2026-11-30 23:00', PhotoCompetition::STATUS_ACTIVE);

        // The last weekly challenge of November hasn't ended yet.
        $this->travelTo(now()->setDate(2026, 12, 1)->setTime(0, 30));
        $this->artisan('app:end-leaderboard-challenge')->assertSuccessful();
        $this->assertSame(0, LeaderboardChallengeWinner::count());

        $finalWeek->update(['status' => PhotoCompetition::STATUS_ENDED]);
        $this->artisan('app:end-leaderboard-challenge')->assertSuccessful();

        // The same order as the leaderboard: seed accounts win like anyone.
        $winners = LeaderboardChallengeWinner::query()->orderBy('position')->get();
        $this->assertSame([$twoWins->id, $seed->id, $oneWin->id], $winners->pluck('user_id')->all());
        $this->assertSame([1000, 500, 200], $winners->pluck('prize_amount')->all());
        $this->assertSame('2026-11-01', $winners[0]->month->toDateString());
        // Nobody to pay for a seed account, so its prize is marked paid.
        $this->assertNull($winners[0]->prize_paid_at);
        $this->assertNotNull($winners[1]->prize_paid_at);
        Notification::assertSentTo($twoWins, LeaderboardChallengeWonNotification::class);
        Notification::assertNotSentTo($seed, LeaderboardChallengeWonNotification::class);
        Notification::assertNotSentTo($neverPlaced, LeaderboardChallengeWonNotification::class);

        // Raising the prizes later never re-runs a finished month.
        $this->setPrizes([5000, 4000, 3000, 2000]);
        $this->artisan('app:end-leaderboard-challenge')->assertSuccessful();
        $this->assertSame(3, LeaderboardChallengeWinner::count());
    }

    public function test_the_leaderboard_shows_the_monthly_prizes(): void
    {
        $this->setPrizes([1000]);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/leaderboard')
            ->assertOk()
            ->assertJsonPath('meta.prizeTiers.0', 1000)
            ->assertJsonPath('meta.monthEndsAt', now()->endOfMonth()->toIso8601String());

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/leaderboard?by=spend')
            ->assertOk()
            ->assertJsonMissingPath('meta.prizeTiers');
    }

    public function test_admins_set_the_prizes_and_pay_a_winner_once_kopokopo_confirms(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);
        $admin = User::factory()->create(['email' => config('admin.email')]);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/leaderboard-challenge/prize-tiers', ['prizeTiers' => [1000, 500]])
            ->assertOk()
            ->assertJsonPath('data.prizeTiers.1', 500)
            ->assertJsonPath('data.prizeTiers.9', 0);

        $winner = LeaderboardChallengeWinner::factory()->create([
            'user_id' => User::factory()->create(['phone' => '0700123456'])->id,
            'month' => '2026-10-01',
            'prize_amount' => 1000,
        ]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/leaderboard-challenge')
            ->assertJsonPath('data.months.0.month', '2026-10')
            ->assertJsonPath('data.months.0.winners.0.id', $winner->id);

        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->once()
                ->withArgs(fn($request) => (int) $request->input('amount') === 1000
                    && $request->input('description') === 'Black Gallery October leaderboard prize (#1)')
                ->andReturn([true, 'Transfer initiated', [
                    'status' => 'success',
                    'location' => 'https://api.kopokopo.com/api/v1/send_money/monthly-transfer',
                ]]);
        });

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/leaderboard-challenge-winners/{$winner->id}/pay")
            ->assertOk()
            ->assertJsonPath('status', true);
        $this->assertSame('monthly-transfer', $winner->fresh()->kopokopo_reference);
        $this->assertNull($winner->fresh()->prize_paid_at);

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'monthly-transfer',
                'attributes' => [
                    'status' => 'Processed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 1000]],
                    'transfer_batches' => [['status' => 'Transferred']],
                    'metadata' => [],
                ],
            ],
        ])->assertOk();

        $this->assertNotNull($winner->fresh()->prize_paid_at);
        Event::assertDispatched(
            KopokopoTransferInitiated::class,
            fn(KopokopoTransferInitiated $event): bool => $event->amount === 1000.0,
        );
    }
}
