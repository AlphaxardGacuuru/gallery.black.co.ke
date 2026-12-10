<?php

namespace Tests\Feature\Admin;

use App\Events\KopokopoTransferInitiated;
use App\Http\Services\KopokopoTransferService;
use App\Http\Services\MPESATransactionService;
use App\Jobs\LoadKopokopoWalletJob;
use App\Models\PhotoCompetition;
use App\Models\PhotoCompetitionWinner;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\AdminPaymentFailedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class PhotoCompetitionWinnersPayoutTest extends TestCase
{
    use RefreshDatabase;

    private function admin(): User
    {
        return User::factory()->create(['email' => config('admin.email')]);
    }

    public function test_admin_can_view_recent_competitions_with_ranked_winners(): void
    {
        $competition = PhotoCompetition::factory()->create();
        $second = PhotoCompetitionWinner::factory()->create([
            'competition_id' => $competition->id,
            'position' => 2,
            'prize_amount' => 300,
        ]);
        $first = PhotoCompetitionWinner::factory()->create([
            'competition_id' => $competition->id,
            'position' => 1,
            'prize_amount' => 500,
        ]);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/admin/photo-competitions/recent');

        $response->assertOk()
            ->assertJsonPath('data.0.winners.0.id', $first->id)
            ->assertJsonPath('data.0.winners.0.position', 1)
            ->assertJsonPath('data.0.winners.1.id', $second->id)
            ->assertJsonPath('data.0.winners.1.position', 2);
    }

    public function test_admin_can_pay_an_unpaid_winner(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);

        $user = User::factory()->create(['phone' => '0700123456']);
        $winner = PhotoCompetitionWinner::factory()->create([
            'user_id' => $user->id,
            'prize_amount' => 750,
        ]);

        // The real Kopokopo/M-Pesa network call happens inside
        // initiateTransfer() via a fresh K2 SDK client the service builds
        // itself (no DI seam) — partial-mocking just that boundary lets the
        // rest of payWinner()'s real logic run (guards, the kopokopo_reference
        // update) while asserting the *request it builds* carries the
        // winner's real prize amount, not the KES 20 that was hardcoded
        // before this change.
        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->once()
                ->withArgs(fn($request) => (int) $request->input('amount') === 750)
                ->andReturn([true, 'Transfer initiated, awaiting confirmation from Kopokopo', [
                    'status' => 'success',
                    'location' => 'https://api.kopokopo.com/api/v1/send_money/winner-transfer-123',
                ]]);
        });

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/admin/photo-competition-winners/{$winner->id}/pay");

        $response->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.kopokopoReference', 'winner-transfer-123');

        $winner->refresh();
        $this->assertNull($winner->prize_paid_at);
        $this->assertSame('winner-transfer-123', $winner->kopokopo_reference);

        // Paying it off is only initiated here, it isn't confirmed paid,
        // and the recipient isn't notified, until Kopokopo's webhook
        // confirms the transfer actually completed (see
        // test_a_confirmed_webhook_marks_the_winner_paid_and_notifies_them
        // below).
        Event::assertNotDispatched(KopokopoTransferInitiated::class);
    }

    public function test_a_second_pay_attempt_is_rejected_while_one_is_already_in_progress(): void
    {
        $winner = PhotoCompetitionWinner::factory()->create([
            'user_id' => User::factory()->create(['phone' => '0700123456'])->id,
            'kopokopo_reference' => 'already-in-flight',
        ]);

        $service = app(KopokopoTransferService::class);
        [$status, $message] = $service->payWinner($winner);

        $this->assertFalse($status);
        $this->assertStringContainsString('already in progress', $message);
    }

    public function test_a_confirmed_webhook_marks_the_winner_paid_and_notifies_them(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);

        $user = User::factory()->create(['phone' => '0700123456']);
        $winner = PhotoCompetitionWinner::factory()->create([
            'user_id' => $user->id,
            'prize_amount' => 750,
            'kopokopo_reference' => 'winner-transfer-123',
        ]);

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'winner-transfer-123',
                'attributes' => [
                    'status' => 'Processed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 750]],
                    'transfer_batches' => [['status' => 'Transferred']],
                    'metadata' => [],
                ],
            ],
        ])->assertOk();

        $this->assertNotNull($winner->fresh()->prize_paid_at);

        Event::assertDispatched(
            KopokopoTransferInitiated::class,
            fn(KopokopoTransferInitiated $event): bool => $event->amount === 750.0,
        );
    }

    public function test_a_transfer_kopokopo_rejects_frees_the_winner_and_alerts_the_admin(): void
    {
        Notification::fake();
        $admin = $this->admin();
        $winner = PhotoCompetitionWinner::factory()
            ->create([
                'user_id' => User::factory()->create(['phone' => '0700123456'])->id,
                'prize_amount' => 750,
            ]);

        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->once()
                ->andReturn([false, 'Insufficient balance', ['status' => 'error']]);
        });

        // The request only queues the transfer, so it reports success.
        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/photo-competition-winners/{$winner->id}/pay")
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertNull($winner->fresh()->kopokopo_reference);

        Notification::assertSentTo(
            $admin,
            AdminPaymentFailedNotification::class,
            fn(AdminPaymentFailedNotification $notification) => str_ends_with($notification->toArray($admin)['message'], 'Insufficient balance'),
        );
    }

    public function test_a_failed_webhook_clears_the_reference_so_the_winner_can_be_retried(): void
    {
        $winner = PhotoCompetitionWinner::factory()->create([
            'user_id' => User::factory()->create(['phone' => '0700123456'])->id,
            'kopokopo_reference' => 'winner-transfer-456',
        ]);

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'winner-transfer-456',
                'attributes' => [
                    'status' => 'Failed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 750]],
                    'metadata' => [],
                    'transfer_batches' => [[
                        'disbursements' => [['status' => 'Failed']],
                    ]],
                ],
            ],
        ])->assertOk();

        $winner->refresh();
        $this->assertNull($winner->prize_paid_at);
        $this->assertNull($winner->kopokopo_reference);
    }

    public function test_paying_an_already_paid_winner_fails_without_a_transfer(): void
    {
        $winner = PhotoCompetitionWinner::factory()->create([
            'user_id' => User::factory()->create(['phone' => '0700123456'])->id,
            'prize_paid_at' => now(),
        ]);

        $service = app(KopokopoTransferService::class);
        [$status, $message] = $service->payWinner($winner);

        $this->assertFalse($status);
        $this->assertStringContainsString('already been paid', $message);
    }

    public function test_paying_a_winner_without_a_phone_fails(): void
    {
        $winner = PhotoCompetitionWinner::factory()->create([
            'user_id' => User::factory()->create(['phone' => null])->id,
        ]);

        $service = app(KopokopoTransferService::class);
        [$status, $message] = $service->payWinner($winner);

        $this->assertFalse($status);
        $this->assertStringContainsString('no M-Pesa phone number', $message);
    }

    public function test_admin_can_update_prize_tiers(): void
    {
        $response = $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/photo-competitions/prize-tiers', [
                'prizeTiers' => [1000, 500, 250],
            ]);

        $response->assertOk()
            ->assertJsonPath('data.prizeTiers', [1000, 500, 250, 0, 0, 0, 0, 0, 0, 0]);

        $this->assertSame(
            [1000, 500, 250, 0, 0, 0, 0, 0, 0, 0],
            Setting::query()->where('key', 'photo_prize_tiers')->value('value')
        );
    }

    public function test_prize_tiers_validation_rejects_negative_or_over_ten_entries(): void
    {
        $admin = $this->admin();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/photo-competitions/prize-tiers', [
                'prizeTiers' => [-1],
            ])
            ->assertUnprocessable();

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/photo-competitions/prize-tiers', [
                'prizeTiers' => array_fill(0, 11, 100),
            ])
            ->assertUnprocessable();
    }

    public function test_admin_can_update_extra_slot_settings(): void
    {
        $response = $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/photo-competitions/extra-slot', [
                'enabled' => true,
                'price' => 100,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.price', 100);

        $this->assertEqualsCanonicalizing(
            ['enabled' => true, 'price' => 100],
            Setting::query()->where('key', 'photo_extra_slot')->value('value')
        );
    }

    public function test_extra_slot_validation_rejects_a_negative_price(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/photo-competitions/extra-slot', [
                'enabled' => true,
                'price' => -1,
            ])
            ->assertUnprocessable();
    }

    public function test_admin_can_update_extra_photo_settings(): void
    {
        $response = $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/photo-competitions/extra-photo', [
                'enabled' => true,
                'price' => 20,
            ]);

        $response->assertOk()
            ->assertJsonPath('data.enabled', true)
            ->assertJsonPath('data.price', 20);

        $this->assertEqualsCanonicalizing(
            ['enabled' => true, 'price' => 20],
            Setting::query()->where('key', 'photo_extra_photo')->value('value')
        );
    }

    public function test_extra_photo_validation_rejects_a_negative_price(): void
    {
        $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/photo-competitions/extra-photo', [
                'enabled' => true,
                'price' => -1,
            ])
            ->assertUnprocessable();
    }

    public function test_non_admins_cannot_update_extra_photo_settings(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->putJson('/api/admin/photo-competitions/extra-photo', [
                'enabled' => true,
                'price' => 20,
            ])
            ->assertForbidden();
    }

    public function test_admin_can_update_active_competition_end_time_without_a_prize_field(): void
    {
        $competition = PhotoCompetition::factory()->create([
            'status' => PhotoCompetition::STATUS_ACTIVE,
        ]);
        $newEndsAt = now()->addDays(2)->setMicroseconds(0);

        $response = $this->actingAs($this->admin(), 'sanctum')
            ->putJson('/api/admin/photo-competitions/active', [
                'endsAt' => $newEndsAt->toIso8601String(),
            ]);

        $response->assertOk();
        $this->assertTrue($newEndsAt->equalTo($competition->fresh()->ends_at));
    }

    /**
     * Two payable winners (500 + 300), plus one of each kind that shouldn't
     * count: already paid, payout in flight, seed account, and no phone.
     */
    private function competitionWithMixedWinners(): PhotoCompetition
    {
        $competition = PhotoCompetition::factory()->create();
        $winner = fn(int $position, int $prize, array $attributes = [], array $user = []) => PhotoCompetitionWinner::factory()->create([
            'competition_id' => $competition->id,
            'position' => $position,
            'prize_amount' => $prize,
            'user_id' => User::factory()->create(['phone' => "070012345{$position}", ...$user])->id,
            ...$attributes,
        ]);

        $winner(1, 500);
        $winner(2, 300);
        $winner(3, 200, ['prize_paid_at' => now()]);
        $winner(4, 100, ['kopokopo_reference' => 'in-flight']);
        $winner(5, 100, [], ['is_seed' => true]);
        $winner(6, 100, [], ['phone' => null]);

        return $competition;
    }

    public function test_recent_competitions_include_what_the_wallet_needs_for_outstanding_prizes(): void
    {
        $this->competitionWithMixedWinners();

        $this->actingAs($this->admin(), 'sanctum')
            ->getJson('/api/admin/photo-competitions/recent')
            ->assertOk()
            ->assertJsonPath('data.0.payoutTotals', [
                'payouts' => 2,
                'prizes' => 800,
                'fees' => 2 * KopokopoTransferService::TRANSFER_FEE,
                'total' => 800 + 2 * KopokopoTransferService::TRANSFER_FEE,
            ]);
    }

    public function test_paying_all_sends_one_transfer_per_person_and_skips_the_flagged(): void
    {
        $competition = $this->competitionWithMixedWinners();
        $twice = User::factory()->create(['phone' => '0700999888', 'name' => 'Twice Winner']);
        $flagged = User::factory()->create(['phone' => '0700999777', 'name' => 'Flagged Winner', 'flag' => ['at' => now()]]);

        collect([[7, 150, $twice], [8, 50, $twice], [9, 50, $flagged]])
            ->each(fn(array $place) => PhotoCompetitionWinner::factory()->create([
                'competition_id' => $competition->id,
                'position' => $place[0],
                'prize_amount' => $place[1],
                'user_id' => $place[2]->id,
            ]));

        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->times(3)
                ->andReturnUsing(fn($request) => [true, 'Transfer initiated', [
                    'location' => 'https://api.kopokopo.com/api/v2/send_money/transfer-' . $request->input('amount'),
                ]]);
        });

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/admin/photo-competitions/{$competition->id}/pay-winners")
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.paid', 3)
            ->assertJsonPath('data.amount', 500 + 300 + 200)
            ->assertJsonPath('data.failed.0.name', 'Flagged Winner');

        $this->assertSame(
            ['transfer-200', 'transfer-200'],
            PhotoCompetitionWinner::query()
                ->where('user_id', $twice->id)
                ->pluck('kopokopo_reference')
                ->all()
        );
        $this->assertDatabaseHas('photo_competition_winners', ['position' => 9, 'kopokopo_reference' => null]);
        $this->assertDatabaseHas('photo_competition_winners', ['position' => 4, 'kopokopo_reference' => 'in-flight']);
    }

    public function test_paying_all_with_nothing_outstanding_says_so(): void
    {
        $competition = PhotoCompetition::factory()->create();

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/admin/photo-competitions/{$competition->id}/pay-winners")
            ->assertOk()
            ->assertJsonPath('status', false)
            ->assertJsonPath('message', 'There are no outstanding prizes to pay');
    }

    public function test_non_admins_cannot_pay_all_winners(): void
    {
        $competition = PhotoCompetition::factory()->create();

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson("/api/admin/photo-competitions/{$competition->id}/pay-winners")
            ->assertForbidden();
    }

    public function test_the_wallet_total_charges_one_fee_per_person(): void
    {
        $competition = $this->competitionWithMixedWinners();

        PhotoCompetitionWinner::query()
            ->where('competition_id', $competition->id)
            ->where('position', 2)
            ->update([
                'user_id' => PhotoCompetitionWinner::query()
                    ->where('competition_id', $competition->id)
                    ->where('position', 1)
                    ->value('user_id'),
            ]);

        $this->assertSame(
            ['payouts' => 1, 'prizes' => 800, 'fees' => KopokopoTransferService::TRANSFER_FEE, 'total' => 800 + KopokopoTransferService::TRANSFER_FEE],
            $competition
                ->load('winners.user')
                ->payoutTotals()
        );
    }

    public function test_a_confirmed_transfer_for_several_places_notifies_the_winner_once(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);

        $user = User::factory()->create(['phone' => '0700123456']);
        $competition = PhotoCompetition::factory()->create();

        collect([[2, 300], [5, 100]])
            ->each(fn(array $place) => PhotoCompetitionWinner::factory()->create([
                'competition_id' => $competition->id,
                'user_id' => $user->id,
                'position' => $place[0],
                'prize_amount' => $place[1],
                'kopokopo_reference' => 'shared-transfer',
            ]));

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'shared-transfer',
                'attributes' => [
                    'status' => 'Processed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 400]],
                    'transfer_batches' => [['status' => 'Transferred']],
                    'metadata' => [],
                ],
            ],
        ])->assertOk();

        $this->assertSame(0, PhotoCompetitionWinner::query()->whereNull('prize_paid_at')->count());

        Event::assertDispatchedTimes(KopokopoTransferInitiated::class, 1);
        Event::assertDispatched(
            KopokopoTransferInitiated::class,
            fn(KopokopoTransferInitiated $event): bool => $event->amount === 400.0
                && str_contains($event->description, '(#2, #5)'),
        );
    }

    public function test_loading_the_wallet_stk_pushes_the_admin_wallet_number_for_the_total(): void
    {
        $competition = $this->competitionWithMixedWinners();
        $expected = 800 + 2 * KopokopoTransferService::TRANSFER_FEE;
        $admin = $this->admin();

        $this->partialMock(MPESATransactionService::class, function ($mock) use ($admin, $expected) {
            $mock->shouldReceive('stkPush')
                ->once()
                ->withArgs(fn(User $payer, $amount, $phone) => $payer->is($admin)
                    && (int) $amount === $expected
                    && $phone === '0700364446')
                ->andReturn(['success', 'Request Sent to Your Phone', ['location' => 'https://x/incoming_payments/abc']]);
        });

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/photo-competitions/{$competition->id}/load-wallet", ['amount' => 1])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.amount', $expected);
    }

    public function test_a_failed_wallet_load_alerts_the_admin_with_kopokopos_reason(): void
    {
        Notification::fake();
        $competition = $this->competitionWithMixedWinners();
        $admin = $this->admin();

        $this->partialMock(MPESATransactionService::class, function ($mock) {
            $mock->shouldReceive('stkPush')
                ->once()
                ->andReturn(['error', 'Request Failed', ['status' => 'error', 'data' => ['errorCode' => 400, 'errorMessage' => 'Till number is invalid']]]);
        });

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/photo-competitions/{$competition->id}/load-wallet")
            ->assertOk()
            ->assertJsonPath('status', true);

        Notification::assertSentTo(
            $admin,
            AdminPaymentFailedNotification::class,
            fn(AdminPaymentFailedNotification $notification) => str_ends_with($notification->toArray($admin)['message'], 'Till number is invalid'),
        );
    }

    public function test_a_wallet_load_that_cant_reach_kopokopo_says_so(): void
    {
        Notification::fake();
        $admin = $this->admin();

        (new LoadKopokopoWalletJob($admin, $this->competitionWithMixedWinners(), 900))
            ->failed(new \ErrorException('Undefined array key "accessToken"'));

        Notification::assertSentTo(
            $admin,
            AdminPaymentFailedNotification::class,
            fn(AdminPaymentFailedNotification $notification) => str_ends_with(
                $notification->toArray($admin)['message'],
                'Kopokopo couldn\'t be reached: Undefined array key "accessToken"',
            ),
        );
    }

    public function test_loading_the_wallet_does_nothing_when_no_prizes_are_outstanding(): void
    {
        $competition = PhotoCompetition::factory()->create();
        PhotoCompetitionWinner::factory()->create(['competition_id' => $competition->id, 'prize_paid_at' => now()]);

        $this->partialMock(MPESATransactionService::class, fn($mock) => $mock->shouldNotReceive('stkPush'));

        $this->actingAs($this->admin(), 'sanctum')
            ->postJson("/api/admin/photo-competitions/{$competition->id}/load-wallet")
            ->assertOk()
            ->assertJsonPath('status', false);
    }

    public function test_non_admins_cannot_load_the_wallet(): void
    {
        $competition = PhotoCompetition::factory()->create();

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson("/api/admin/photo-competitions/{$competition->id}/load-wallet")
            ->assertForbidden();
    }
}
