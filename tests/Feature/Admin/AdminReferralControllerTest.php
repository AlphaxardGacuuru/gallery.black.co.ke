<?php

namespace Tests\Feature\Admin;

use App\Events\KopokopoTransferInitiated;
use App\Http\Services\KopokopoTransferService;
use App\Http\Services\MPESATransactionService;
use App\Models\Photo;
use App\Models\Referral;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\ReferralSignupNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Tests\TestCase;

class AdminReferralControllerTest extends TestCase
{
    use RefreshDatabase;

    public function test_the_leaderboard_includes_each_referrers_phone_number(): void
    {
        $admin = User::factory()->create(['email' => config('admin.email')]);
        $referrer = User::factory()->create(['phone' => '0700123456']);
        Referral::create(['referrer_id' => $referrer->id, 'referred_id' => User::factory()->create()->id]);

        $response = $this->actingAs($admin, 'sanctum')->getJson('/api/admin/referrals');

        $response->assertOk()
            ->assertJsonPath('data.leaderboard.0.userId', $referrer->id)
            ->assertJsonPath('data.leaderboard.0.phone', '0700123456');
    }

    public function test_admin_can_attach_a_referrer_to_a_user_who_signed_up_without_one(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['email' => config('admin.email')]);
        $referrer = User::factory()->create();
        $referred = User::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/users/{$referred->id}/referrer", ['referrerId' => $referrer->id])
            ->assertCreated()
            ->assertJsonPath('data.referrerName', $referrer->name);

        $this->assertDatabaseHas('referrals', [
            'referrer_id' => $referrer->id,
            'referred_id' => $referred->id,
        ]);

        Notification::assertSentTo($referrer, ReferralSignupNotification::class);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/users')
            ->assertOk()
            ->assertJsonFragment(['referredBy' => ['id' => $referrer->id, 'name' => $referrer->name]]);
    }

    public function test_a_user_who_already_has_a_referrer_cannot_get_another(): void
    {
        Notification::fake();
        $admin = User::factory()->create(['email' => config('admin.email')]);
        $referred = User::factory()->create();
        $originalReferrer = User::factory()->create();
        Referral::create(['referrer_id' => $originalReferrer->id, 'referred_id' => $referred->id]);

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/users/{$referred->id}/referrer", ['referrerId' => User::factory()->create()->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('referrerId');

        $this->assertDatabaseCount('referrals', 1);
        Notification::assertNothingSent();
    }

    public function test_a_user_cannot_be_attached_as_their_own_referrer(): void
    {
        $admin = User::factory()->create(['email' => config('admin.email')]);
        $user = User::factory()->create();

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/users/{$user->id}/referrer", ['referrerId' => $user->id])
            ->assertUnprocessable()
            ->assertJsonValidationErrors('referrerId');

        $this->assertDatabaseCount('referrals', 0);
    }

    public function test_non_admins_cannot_attach_a_referrer(): void
    {
        $referred = User::factory()->create();

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson("/api/admin/users/{$referred->id}/referrer", ['referrerId' => User::factory()->create()->id])
            ->assertForbidden();

        $this->assertDatabaseCount('referrals', 0);
    }

    private function setThresholdAndReward(int $threshold, float $rewardAmount): void
    {
        Setting::query()->updateOrCreate(['key' => 'referral_threshold'], ['value' => $threshold]);
        Setting::query()->updateOrCreate(['key' => 'referral_reward_amount'], ['value' => $rewardAmount]);
    }

    public function test_paying_a_referrer_initiates_a_transfer_without_marking_referrals_paid_yet(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);
        $this->setThresholdAndReward(threshold: 2, rewardAmount: 100);

        $referrer = User::factory()->create(['phone' => '0700123456']);
        $referrals = collect([
            Referral::create(['referrer_id' => $referrer->id, 'referred_id' => User::factory()->create()->id]),
            Referral::create(['referrer_id' => $referrer->id, 'referred_id' => User::factory()->create()->id]),
        ]);

        // Same partial-mock boundary as PhotoCompetitionWinnersPayoutTest:
        // the real Kopokopo/M-Pesa call happens inside initiateTransfer()
        // via a fresh K2 SDK client built inside the service, so only that
        // call is mocked, while payReferrer()'s own logic (guards, the
        // kopokopo_reference/amount_paid update) runs for real.
        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->once()
                ->withArgs(fn($request) => (int) $request->input('amount') === 100)
                ->andReturn([true, 'Transfer initiated, awaiting confirmation from Kopokopo', [
                    'status' => 'success',
                    'location' => 'https://api.kopokopo.com/api/v1/send_money/referrer-transfer-123',
                ]]);
        });

        $admin = User::factory()->create(['email' => config('admin.email')]);

        $response = $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/referrals/{$referrer->id}/pay");

        $response->assertOk()->assertJsonPath('status', true);

        foreach ($referrals as $referral) {
            $referral->refresh();
            $this->assertNull($referral->paid_at);
            $this->assertSame('referrer-transfer-123', $referral->kopokopo_reference);
            $this->assertEquals(50.0, (float) $referral->amount_paid);
        }

        Event::assertNotDispatched(KopokopoTransferInitiated::class);
    }

    public function test_referrals_keep_the_price_they_were_made_at_when_the_reward_changes(): void
    {
        $this->setThresholdAndReward(threshold: 2, rewardAmount: 100);
        Setting::query()->updateOrCreate(['key' => 'referral_photo_bonus_amount'], ['value' => 20]);

        $referrer = User::factory()->create(['phone' => '0700123456']);
        $posters = User::factory()
            ->count(2)
            ->create()
            ->each(fn(User $poster) => Photo::factory()->create(['user_id' => $poster->id]));
        $old = collect([
            Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $posters[0]->id]),
            Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $posters[1]->id]),
            Referral::create(['referrer_id' => $referrer->id, 'referred_id' => User::factory()->create()->id]),
        ]);

        // The reward doubles and the photo bonus triples. Only referrals
        // made from now on earn the new prices.
        $this->setThresholdAndReward(threshold: 2, rewardAmount: 200);
        Setting::query()->updateOrCreate(['key' => 'referral_photo_bonus_amount'], ['value' => 60]);
        $new = Referral::create(['referrer_id' => $referrer->id, 'referred_id' => User::factory()->create()->id]);

        $admin = User::factory()->create(['email' => config('admin.email')]);

        // Two full batches: 3 old referrals at 50 each, 1 new one at 100,
        // plus one batch of photo bonuses from the two old posters at 10
        // each (20 / 2, not 60 / 2).
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals')
            ->assertJsonPath('data.leaderboard.0.eligibleAmount', 270);

        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->once()
                ->withArgs(fn($request) => (int) $request->input('amount') === 270)
                ->andReturn([true, 'Transfer initiated', [
                    'status' => 'success',
                    'location' => 'https://api.kopokopo.com/api/v1/send_money/frozen-prices',
                ]]);
        });

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/referrals/{$referrer->id}/pay")
            ->assertOk()
            ->assertJsonPath('status', true);

        foreach ($old as $referral) {
            $this->assertEquals(50.0, (float) $referral->fresh()->amount_paid);
        }
        $this->assertEquals(100.0, (float) $new->fresh()->amount_paid);
        $this->assertEquals(10.0, (float) $old[0]->fresh()->photo_bonus_amount);
        $this->assertEquals(10.0, (float) $old[1]->fresh()->photo_bonus_amount);
    }

    public function test_a_confirmed_webhook_marks_referrals_paid_and_notifies_the_referrer(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);

        $referrer = User::factory()->create(['phone' => '0700123456']);
        $referrals = collect([
            Referral::create([
                'referrer_id' => $referrer->id,
                'referred_id' => User::factory()->create()->id,
                'kopokopo_reference' => 'referrer-transfer-123',
                'amount_paid' => 50,
            ]),
            Referral::create([
                'referrer_id' => $referrer->id,
                'referred_id' => User::factory()->create()->id,
                'kopokopo_reference' => 'referrer-transfer-123',
                'amount_paid' => 50,
            ]),
        ]);

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'referrer-transfer-123',
                'attributes' => [
                    'status' => 'Processed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 100]],
                    'transfer_batches' => [['status' => 'Transferred']],
                    'metadata' => [],
                ],
            ],
        ])->assertOk();

        foreach ($referrals as $referral) {
            $this->assertNotNull($referral->fresh()->paid_at);
        }

        Event::assertDispatched(
            KopokopoTransferInitiated::class,
            fn(KopokopoTransferInitiated $event): bool => $event->amount === 100.0,
        );
    }

    public function test_a_failed_webhook_clears_the_referral_payout_so_it_can_be_retried(): void
    {
        $referrer = User::factory()->create(['phone' => '0700123456']);
        $referral = Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => User::factory()->create()->id,
            'kopokopo_reference' => 'referrer-transfer-456',
            'amount_paid' => 50,
        ]);

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'referrer-transfer-456',
                'attributes' => [
                    'status' => 'Failed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 50]],
                    'metadata' => [],
                    'transfer_batches' => [[
                        'disbursements' => [['status' => 'Failed']],
                    ]],
                ],
            ],
        ])->assertOk();

        $referral->refresh();
        $this->assertNull($referral->paid_at);
        $this->assertNull($referral->kopokopo_reference);
        $this->assertNull($referral->amount_paid);
    }

    public function test_a_transfer_rejected_without_disbursements_frees_the_referrals_for_another_payout(): void
    {
        $referrer = User::factory()->create(['phone' => '0700123456']);
        $referral = Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => User::factory()->create()->id,
            'kopokopo_reference' => 'referrer-transfer-789',
            'amount_paid' => 50,
        ]);

        // e.g. the Kopokopo account didn't have enough balance.
        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'referrer-transfer-789',
                'attributes' => [
                    'status' => 'Failed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 50]],
                    'metadata' => [],
                    'transfer_batches' => [],
                ],
            ],
        ])->assertOk();

        $referral->refresh();
        $this->assertNull($referral->kopokopo_reference);
        $this->assertNull($referral->amount_paid);
        $this->assertSame([$referral->id], Referral::eligiblePayout($referrer->id, 1)['referralIds']);
    }

    public function test_admin_can_set_the_photo_bonus_next_to_the_referral_reward(): void
    {
        $admin = User::factory()->create(['email' => config('admin.email')]);

        $this->actingAs($admin, 'sanctum')
            ->putJson('/api/admin/referrals/settings', [
                'threshold' => 5,
                'rewardAmount' => 50,
                'photoBonusAmount' => 20,
            ])
            ->assertOk();

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals')
            ->assertOk()
            ->assertJsonPath('data.photoBonusAmount', 20);

        $this->actingAs(User::factory()->create(), 'sanctum')
            ->getJson('/api/referrals/settings')
            ->assertOk()
            ->assertJsonPath('data.photoBonusAmount', 20);
    }

    public function test_photo_bonuses_are_paid_for_each_full_batch_of_referrals_who_post(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);
        $this->setThresholdAndReward(threshold: 2, rewardAmount: 100);
        Setting::query()->updateOrCreate(['key' => 'referral_photo_bonus_amount'], ['value' => 40]);

        $referrer = User::factory()->create(['phone' => '0700123456']);
        $poster = User::factory()->create();
        $lurker = User::factory()->create();
        Photo::factory()->count(2)->create(['user_id' => $poster->id]);
        $postedReferral = Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $poster->id]);
        $lurkerReferral = Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $lurker->id]);

        $admin = User::factory()->create(['email' => config('admin.email')]);

        // One batch of sign-ups, but only one of the two has posted, so
        // the photo bonus batch isn't full yet.
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals')
            ->assertJsonPath('data.leaderboard.0.eligibleAmount', 100);

        $secondPoster = User::factory()->create();
        Photo::factory()->create(['user_id' => $secondPoster->id]);
        $secondPostedReferral = Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $secondPoster->id]);

        // Still one batch of sign-ups (the third waits for a fourth), and
        // now one batch of posters: 2 x 20, once each however many photos.
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals')
            ->assertJsonPath('data.leaderboard.0.eligibleAmount', 140);

        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->once()
                ->withArgs(fn($request) => (int) $request->input('amount') === 140)
                ->andReturn([true, 'Transfer initiated', [
                    'status' => 'success',
                    'location' => 'https://api.kopokopo.com/api/v1/send_money/bonus-transfer-1',
                ]]);
        });

        $this->actingAs($admin, 'sanctum')
            ->postJson("/api/admin/referrals/{$referrer->id}/pay")
            ->assertOk()
            ->assertJsonPath('status', true);

        collect([$postedReferral, $secondPostedReferral])
            ->each(function (Referral $referral) {
                $referral->refresh();
                $this->assertSame('bonus-transfer-1', $referral->photo_bonus_reference);
                $this->assertEquals(20.0, (float) $referral->photo_bonus_amount);
                $this->assertNull($referral->photo_bonus_paid_at);
            });
        $this->assertNull($lurkerReferral->fresh()->photo_bonus_reference);
        // The third sign-up's reward hasn't been earned yet.
        $this->assertNull($secondPostedReferral->kopokopo_reference);

        // While that transfer is in flight, nothing is owed again.
        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals')
            ->assertJsonPath('data.leaderboard.0.eligibleAmount', 0);
    }

    public function test_one_transfer_pays_the_batch_reward_and_photo_bonuses_together(): void
    {
        $this->setThresholdAndReward(threshold: 2, rewardAmount: 100);
        Setting::query()->updateOrCreate(['key' => 'referral_photo_bonus_amount'], ['value' => 20]);

        $referrer = User::factory()->create(['phone' => '0700123456']);
        User::factory()
            ->count(2)
            ->create()
            ->each(function (User $poster) use ($referrer) {
                Photo::factory()->create(['user_id' => $poster->id]);
                Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $poster->id]);
            });

        $this->partialMock(KopokopoTransferService::class, function ($mock) {
            $mock->shouldReceive('initiateTransfer')
                ->once()
                ->withArgs(fn($request) => (int) $request->input('amount') === 120)
                ->andReturn([true, 'Transfer initiated', [
                    'status' => 'success',
                    'location' => 'https://api.kopokopo.com/api/v1/send_money/combined-transfer',
                ]]);
        });

        $this->actingAs(User::factory()->create(['email' => config('admin.email')]), 'sanctum')
            ->postJson("/api/admin/referrals/{$referrer->id}/pay")
            ->assertOk()
            ->assertJsonPath('status', true);

        $this->assertSame(2, Referral::where('kopokopo_reference', 'combined-transfer')->count());
        $this->assertSame(2, Referral::where('photo_bonus_reference', 'combined-transfer')->count());
    }

    public function test_a_confirmed_webhook_marks_photo_bonuses_paid_and_notifies_the_whole_amount(): void
    {
        Event::fake([KopokopoTransferInitiated::class]);

        $referrer = User::factory()->create(['phone' => '0700123456']);
        $both = Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => User::factory()->create()->id,
            'kopokopo_reference' => 'combined-transfer',
            'amount_paid' => 50,
            'photo_bonus_reference' => 'combined-transfer',
            'photo_bonus_amount' => 20,
        ]);
        $bonusOnly = Referral::create([
            'referrer_id' => $referrer->id,
            'referred_id' => User::factory()->create()->id,
            'photo_bonus_reference' => 'combined-transfer',
            'photo_bonus_amount' => 20,
        ]);

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'combined-transfer',
                'attributes' => [
                    'status' => 'Processed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 90]],
                    'transfer_batches' => [['status' => 'Transferred']],
                    'metadata' => [],
                ],
            ],
        ])->assertOk();

        $this->assertNotNull($both->fresh()->paid_at);
        $this->assertNotNull($both->fresh()->photo_bonus_paid_at);
        $this->assertNotNull($bonusOnly->fresh()->photo_bonus_paid_at);
        $this->assertNull($bonusOnly->fresh()->paid_at);

        Event::assertDispatchedTimes(KopokopoTransferInitiated::class, 1);
        Event::assertDispatched(
            KopokopoTransferInitiated::class,
            fn(KopokopoTransferInitiated $event): bool => $event->amount === 90.0,
        );
        $this->assertSame(90, Referral::summary()['totalPaidOut']);
    }

    public function test_a_failed_webhook_clears_the_photo_bonus_so_it_can_be_retried(): void
    {
        $referral = Referral::create([
            'referrer_id' => User::factory()->create(['phone' => '0700123456'])->id,
            'referred_id' => User::factory()->create()->id,
            'photo_bonus_reference' => 'bonus-transfer-2',
            'photo_bonus_amount' => 20,
        ]);

        $this->postJson('/api/kopokopo-transfers', [
            'data' => [
                'id' => 'bonus-transfer-2',
                'attributes' => [
                    'status' => 'Failed',
                    'created_at' => now()->toIso8601String(),
                    'currency' => 'KES',
                    'destinations' => [['amount' => 20]],
                    'metadata' => [],
                    'transfer_batches' => [[
                        'disbursements' => [['status' => 'Failed']],
                    ]],
                ],
            ],
        ])->assertOk();

        $referral->refresh();
        $this->assertNull($referral->photo_bonus_paid_at);
        $this->assertNull($referral->photo_bonus_reference);
        $this->assertNull($referral->photo_bonus_amount);
    }

    public function test_the_referral_history_can_be_searched_by_referrer_and_referred_user(): void
    {
        $admin = User::factory()
            ->create(['email' => config('admin.email')]);
        $jane = User::factory()
            ->create(['name' => 'Jane Wanjiru', 'email' => 'jane@example.com']);
        $tom = User::factory()
            ->create(['name' => 'Tom Otieno']);
        $amina = User::factory()
            ->create(['name' => 'Amina Hassan']);
        $brian = User::factory()
            ->create(['name' => 'Brian Kiprop']);

        Referral::query()
            ->create(['referrer_id' => $jane->id, 'referred_id' => $amina->id]);
        Referral::query()
            ->create(['referrer_id' => $jane->id, 'referred_id' => $brian->id]);
        Referral::query()
            ->create(['referrer_id' => $tom->id, 'referred_id' => $jane->id]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?referrer=jane@example')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('meta.total', 2);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?referred=jane')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.referrerName', 'Tom Otieno');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?referrer=jane&referred=brian')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.referredName', 'Brian Kiprop');
    }

    public function test_admin_can_filter_referrals_by_flagged_reward_paid_and_photo_bonus_paid(): void
    {
        $admin = User::factory()
            ->create(['email' => config('admin.email')]);
        $referrer = User::factory()
            ->create();
        $referral = fn (array $user, array $attributes = []) => Referral::query()
            ->create([
                'referrer_id' => $referrer->id,
                'referred_id' => User::factory()->create($user)->id,
                ...$attributes,
            ]);

        $referral(['name' => 'Flagged Fiona', 'flag' => ['at' => now()]]);
        $referral(['name' => 'Rewarded Ruth'], ['paid_at' => now(), 'amount_paid' => 50]);
        $referral(['name' => 'Bonus Ben'], ['photo_bonus_paid_at' => now(), 'photo_bonus_amount' => 50]);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?flagged=yes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.referredName', 'Flagged Fiona')
            ->assertJsonPath('data.0.referredFlagged', true);

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?flagged=no')
            ->assertOk()
            ->assertJsonCount(2, 'data');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?reward_paid=yes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.referredName', 'Rewarded Ruth');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?photo_bonus_paid=yes')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.referredName', 'Bonus Ben');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?reward_paid=no&photo_bonus_paid=no')
            ->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.referredName', 'Flagged Fiona');

        $this->actingAs($admin, 'sanctum')
            ->getJson('/api/admin/referrals/recent?flagged=maybe')
            ->assertUnprocessable();
    }

    public function test_users_see_what_their_referrals_have_paid_and_still_owe_them(): void
    {
        $this->setThresholdAndReward(2, 100);

        $referrer = User::factory()
            ->create();
        $referral = fn (array $attributes = []) => Referral::query()
            ->create([
                'referrer_id' => $referrer->id,
                'referred_id' => User::factory()->create()->id,
                ...$attributes,
            ]);

        // Paid: a confirmed batch reward and a confirmed photo bonus.
        $referral(['paid_at' => now(), 'amount_paid' => 100, 'kopokopo_reference' => 'paid-ref']);
        $referral(['photo_bonus_paid_at' => now(), 'photo_bonus_amount' => 20, 'photo_bonus_reference' => 'bonus-ref']);
        // On its way: sent, but Kopokopo hasn't confirmed it.
        $referral(['amount_paid' => 50, 'kopokopo_reference' => 'pending-ref']);
        // Owed: two unpaid referrals make a full batch at 50 each.
        $referral();
        $referral();
        // Someone else's referral doesn't count.
        Referral::query()
            ->create([
                'referrer_id' => User::factory()->create()->id,
                'referred_id' => User::factory()->create()->id,
                'paid_at' => now(),
                'amount_paid' => 500,
            ]);

        $this->actingAs($referrer, 'sanctum')
            ->getJson('/api/referrals/mine')
            ->assertOk()
            ->assertJsonPath('meta.earnings', ['paid' => 120, 'pending' => 50, 'owed' => 100]);
    }

    /**
     * Two referrers owed a full batch each (KES 100), one with a leftover
     * referral that isn't owed yet, and one short of a batch.
     */
    private function referrersOwedTwoBatches(): void
    {
        $this->setThresholdAndReward(threshold: 2, rewardAmount: 100);

        collect([2, 3, 1])->each(function (int $count) {
            $referrer = User::factory()->create();

            User::factory()
                ->count($count)
                ->create()
                ->each(fn(User $referred) => Referral::create(['referrer_id' => $referrer->id, 'referred_id' => $referred->id]));
        });
    }

    public function test_the_referrals_page_shows_what_the_wallet_needs_to_pay_everyone_owed(): void
    {
        $this->referrersOwedTwoBatches();

        $this->actingAs(User::factory()->create(['email' => config('admin.email')]), 'sanctum')
            ->getJson('/api/admin/referrals')
            ->assertOk()
            ->assertJsonPath('data.payoutTotals', [
                'payouts' => 2,
                'rewards' => 200,
                'fees' => 2 * KopokopoTransferService::TRANSFER_FEE,
                'total' => 200 + 2 * KopokopoTransferService::TRANSFER_FEE,
            ]);
    }

    public function test_loading_the_wallet_stk_pushes_the_admin_wallet_number_for_what_referrers_are_owed(): void
    {
        $this->referrersOwedTwoBatches();
        $expected = 200 + 2 * KopokopoTransferService::TRANSFER_FEE;
        $admin = User::factory()->create(['email' => config('admin.email')]);

        $this->partialMock(MPESATransactionService::class, function ($mock) use ($admin, $expected) {
            $mock->shouldReceive('stkPush')
                ->once()
                ->withArgs(fn(User $payer, $amount, $phone) => $payer->is($admin)
                    && (int) $amount === $expected
                    && $phone === config('admin.wallet_phone'))
                ->andReturn(['success', 'Request Sent to Your Phone', ['location' => 'https://x/incoming_payments/abc']]);
        });

        $this->actingAs($admin, 'sanctum')
            ->postJson('/api/admin/referrals/load-wallet', ['amount' => 1])
            ->assertOk()
            ->assertJsonPath('status', true)
            ->assertJsonPath('data.amount', $expected);
    }

    public function test_loading_the_wallet_does_nothing_when_no_referrer_is_owed(): void
    {
        $this->setThresholdAndReward(threshold: 2, rewardAmount: 100);
        Referral::create(['referrer_id' => User::factory()->create()->id, 'referred_id' => User::factory()->create()->id]);

        $this->partialMock(MPESATransactionService::class, fn($mock) => $mock->shouldNotReceive('stkPush'));

        $this->actingAs(User::factory()->create(['email' => config('admin.email')]), 'sanctum')
            ->postJson('/api/admin/referrals/load-wallet')
            ->assertOk()
            ->assertJsonPath('status', false);
    }

    public function test_non_admins_cannot_load_the_wallet_for_referrals(): void
    {
        $this->actingAs(User::factory()->create(), 'sanctum')
            ->postJson('/api/admin/referrals/load-wallet')
            ->assertForbidden();
    }
}
