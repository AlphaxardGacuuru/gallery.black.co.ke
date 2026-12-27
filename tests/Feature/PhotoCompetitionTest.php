<?php

namespace Tests\Feature;

use App\Events\PhotoCompetitionStarted;
use App\Models\Photo;
use App\Models\PhotoCompetition;
use App\Models\PhotoCompetitionWinner;
use App\Models\PhotoPurchase;
use App\Models\PhotoSlotPurchase;
use App\Models\Setting;
use App\Models\User;
use App\Notifications\PhotoCompetitionEndedNotification;
use App\Notifications\PhotoCompetitionStartedNotification;
use App\Notifications\PhotoCompetitionWonNotification;
use App\Notifications\PhotoLikedNotification;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\Facades\Notification;
use Illuminate\Support\Facades\Storage;
use Tests\TestCase;

class PhotoCompetitionTest extends TestCase
{
    use RefreshDatabase;

    public function test_start_command_creates_active_competition(): void
    {
        Event::fake([PhotoCompetitionStarted::class]);

        $this->artisan('app:start-photo-competition')->assertSuccessful();

        $this->assertDatabaseCount('photo_competitions', 1);
        $competition = PhotoCompetition::first();
        $this->assertSame(PhotoCompetition::STATUS_ACTIVE, $competition->status);

        Event::assertDispatched(
            PhotoCompetitionStarted::class,
            fn(PhotoCompetitionStarted $event): bool => $event->competition->is($competition),
        );
    }

    public function test_start_event_notifies_only_users_with_push_subscriptions(): void
    {
        Notification::fake();

        $subscribedUser = User::factory()->create();
        $subscribedUser->updatePushSubscription('https://example.com/push/subscribed');
        $unsubscribedUser = User::factory()->create();
        $competition = PhotoCompetition::factory()->create();

        PhotoCompetitionStarted::dispatch($competition);

        Notification::assertSentTo($subscribedUser, PhotoCompetitionStartedNotification::class);
        Notification::assertNotSentTo($unsubscribedUser, PhotoCompetitionStartedNotification::class);
    }

    public function test_current_endpoint_returns_active_competition_with_photos(): void
    {
        $this->artisan('app:start-photo-competition');

        $competition = PhotoCompetition::first();
        $user = User::factory()->create();
        $photo = $competition->photos()->create([
            'user_id' => $user->id,
            'disk' => 'public',
            'path' => 'photos/test.jpg',
        ]);

        $response = $this->getJson('/api/photos/current');

        $response->assertOk()
            ->assertJsonPath('data.id', $competition->id)
            ->assertJsonPath('data.photos.0.id', $photo->id);
    }

    public function test_current_endpoint_still_shows_a_signed_in_viewers_own_likes(): void
    {
        $this->artisan('app:start-photo-competition');

        $competition = PhotoCompetition::first();
        $viewer = User::factory()->create();
        $photo = $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/test.jpg',
        ]);
        $photo->likes()->create(['user_id' => $viewer->id]);

        $this->getJson('/api/photos/current')
            ->assertOk()
            ->assertJsonPath('data.photos.0.isLikedByViewer', false)
            ->assertJsonPath('extraSlot.hasPaidExtraSlot', false);

        $this->actingAs($viewer, 'sanctum')
            ->getJson('/api/photos/current')
            ->assertOk()
            ->assertJsonPath('data.photos.0.isLikedByViewer', true);
    }

    public function test_current_endpoint_exposes_prize_tiers_from_settings(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => [750, 250]]
        );

        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/photos/current');

        $response->assertOk()->assertJsonPath(
            'prizeTiers',
            [750, 250, 0, 0, 0, 0, 0, 0, 0, 0]
        );
    }

    public function test_current_endpoint_exposes_extra_photo_state(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'photo_extra_photo'],
            ['value' => ['enabled' => true, 'price' => 20]]
        );
        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();
        $user = User::factory()->create();
        PhotoSlotPurchase::factory()->paid()->extraPhoto()->count(2)->create([
            'user_id' => $user->id,
            'competition_id' => $competition->id,
        ]);

        $response = $this->actingAs($user)->getJson('/api/photos/current');

        $response->assertOk()
            ->assertJsonPath('extraPhoto.enabled', true)
            ->assertJsonPath('extraPhoto.price', 20)
            ->assertJsonPath('extraPhoto.paidPhotoSlotsCount', 2)
            ->assertJsonPath('extraPhoto.maxPhotos', 3);
    }

    public function test_extra_photo_max_is_capped_at_five(): void
    {
        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();
        $user = User::factory()->create();
        PhotoSlotPurchase::factory()->paid()->extraPhoto()->count(6)->create([
            'user_id' => $user->id,
            'competition_id' => $competition->id,
        ]);

        $response = $this->actingAs($user)->getJson('/api/photos/current');

        $response->assertOk()->assertJsonPath('extraPhoto.maxPhotos', 5);
    }

    public function test_extra_photo_pending_purchase_id_is_null_once_stale(): void
    {
        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();
        $user = User::factory()->create();
        PhotoSlotPurchase::factory()->extraPhoto()->create([
            'user_id' => $user->id,
            'competition_id' => $competition->id,
            'status' => PhotoSlotPurchase::STATUS_PENDING,
            'created_at' => now()->subMinutes(PhotoSlotPurchase::PENDING_TTL_MINUTES + 1),
        ]);

        $response = $this->actingAs($user)->getJson('/api/photos/current');

        $response->assertOk()->assertJsonPath('extraPhoto.pendingPurchaseId', null);
    }

    public function test_extra_slot_state_is_unaffected_by_a_paid_extra_photo_purchase(): void
    {
        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();
        $user = User::factory()->create();
        PhotoSlotPurchase::factory()->paid()->extraPhoto()->create([
            'user_id' => $user->id,
            'competition_id' => $competition->id,
        ]);

        $response = $this->actingAs($user)->getJson('/api/photos/current');

        $response->assertOk()->assertJsonPath('extraSlot.hasPaidExtraSlot', false);
    }

    public function test_a_like_is_permanent_so_liking_again_changes_nothing(): void
    {
        Storage::fake('public');

        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();
        $author = User::factory()->create();
        $viewer = User::factory()->create();

        $photo = $competition->photos()->create([
            'user_id' => $author->id,
            'disk' => 'public',
            'path' => 'photos/test.jpg',
        ]);

        $this->actingAs($viewer)
            ->postJson("/api/photos/{$photo->id}/like")
            ->assertOk()
            ->assertJsonPath('data.likesCount', 1)
            ->assertJsonPath('data.isLikedByViewer', true);

        $this->assertSame(1, $photo->fresh()->likes_count);

        $this->actingAs($viewer)
            ->postJson("/api/photos/{$photo->id}/like")
            ->assertOk()
            ->assertJsonPath('data.likesCount', 1)
            ->assertJsonPath('data.isLikedByViewer', true);

        $this->assertSame(1, $photo->fresh()->likes_count);
    }

    public function test_liking_a_photo_notifies_its_owner(): void
    {
        Notification::fake();
        Storage::fake('public');

        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();
        $author = User::factory()->create();
        $viewer = User::factory()->create();

        $photo = $competition->photos()->create([
            'user_id' => $author->id,
            'disk' => 'public',
            'path' => 'photos/test.jpg',
        ]);

        $this->actingAs($viewer)
            ->postJson("/api/photos/{$photo->id}/like")
            ->assertOk();

        Notification::assertSentTo($author, PhotoLikedNotification::class);
        Notification::assertNothingSentTo($viewer);
    }

    public function test_end_command_creates_top_ranked_winner_rows(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => [500, 300, 100]]
        );

        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();

        $fourthPlace = $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/fourth.jpg',
            'likes_count' => 1,
        ]);
        $thirdPlace = $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/third.jpg',
            'likes_count' => 3,
        ]);
        $secondPlace = $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/second.jpg',
            'likes_count' => 4,
        ]);
        $firstPlace = $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/first.jpg',
            'likes_count' => 5,
        ]);

        $this->artisan('app:end-photo-competition')->assertSuccessful();

        $competition->refresh();
        $this->assertSame(PhotoCompetition::STATUS_ENDED, $competition->status);
        $this->assertCount(3, $competition->winners);

        $winners = $competition->winners;
        $this->assertSame($firstPlace->id, $winners[0]->photo_id);
        $this->assertSame($firstPlace->user_id, $winners[0]->user_id);
        $this->assertSame(1, $winners[0]->position);
        $this->assertSame(500, $winners[0]->prize_amount);

        $this->assertSame($secondPlace->id, $winners[1]->photo_id);
        $this->assertSame(2, $winners[1]->position);
        $this->assertSame(300, $winners[1]->prize_amount);

        $this->assertSame($thirdPlace->id, $winners[2]->photo_id);
        $this->assertSame(3, $winners[2]->position);
        $this->assertSame(100, $winners[2]->prize_amount);

        $this->assertFalse($competition->winners->pluck('photo_id')->contains($fourthPlace->id));
    }

    public function test_end_command_stops_at_first_zero_tier(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => [500, 0, 100]]
        );

        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();

        foreach (range(1, 3) as $i) {
            $competition->photos()->create([
                'user_id' => User::factory()->create()->id,
                'disk' => 'public',
                'path' => "photos/{$i}.jpg",
                'likes_count' => $i,
            ]);
        }

        $this->artisan('app:end-photo-competition');

        $competition->refresh();
        $this->assertCount(1, $competition->winners);
        $this->assertSame(1, $competition->winners->first()->position);
    }

    public function test_end_command_defaults_to_position_one_only_when_tiers_setting_absent(): void
    {
        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();

        $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/only.jpg',
            'likes_count' => 5,
        ]);

        $this->artisan('app:end-photo-competition');

        $competition->refresh();
        $this->assertCount(1, $competition->winners);
        $this->assertSame(500, $competition->winners->first()->prize_amount);
    }

    public function test_end_command_creates_no_winners_when_no_photos_submitted(): void
    {
        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();

        $this->artisan('app:end-photo-competition')->assertSuccessful();

        $competition->refresh();
        $this->assertSame(PhotoCompetition::STATUS_ENDED, $competition->status);
        $this->assertCount(0, $competition->winners);
    }

    public function test_end_command_verifies_winners_but_not_other_entrants(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => [500]]
        );

        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();

        $winner = User::factory()->create();
        $runnerUp = User::factory()->create();
        $competition->photos()->create([
            'user_id' => $winner->id,
            'disk' => 'public',
            'path' => 'photos/winner.jpg',
            'likes_count' => 5,
        ]);
        $competition->photos()->create([
            'user_id' => $runnerUp->id,
            'disk' => 'public',
            'path' => 'photos/runner-up.jpg',
            'likes_count' => 1,
        ]);

        $this->artisan('app:end-photo-competition')->assertSuccessful();

        $this->assertTrue((bool) $winner->fresh()->verified);
        $this->assertFalse((bool) $runnerUp->fresh()->verified);

        $winningPhotoId = $competition->photos()->where('user_id', $winner->id)->value('id');
        $this->actingAs($runnerUp)
            ->getJson("/api/photos/{$winningPhotoId}")
            ->assertOk()
            ->assertJsonPath('data.userVerified', true);
    }

    public function test_end_command_notifies_all_participants_and_winners_separately(): void
    {
        Notification::fake();

        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => [500]]
        );

        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();

        $winner = User::factory()->create();
        $runnerUp = User::factory()->create();

        $competition->photos()->create([
            'user_id' => $winner->id,
            'disk' => 'public',
            'path' => 'photos/winner.jpg',
            'likes_count' => 5,
        ]);
        $competition->photos()->create([
            'user_id' => $runnerUp->id,
            'disk' => 'public',
            'path' => 'photos/runner-up.jpg',
            'likes_count' => 1,
        ]);

        // The listener runs off the real event, dispatched by the command —
        // fire it directly (rather than faking Event) so both the winner
        // notification and the ended notification actually get sent.
        $this->artisan('app:end-photo-competition');

        $competition->refresh();

        Notification::assertSentTo($winner, PhotoCompetitionWonNotification::class);
        Notification::assertSentTo($winner, PhotoCompetitionEndedNotification::class);
        Notification::assertSentTo($runnerUp, PhotoCompetitionEndedNotification::class);
        Notification::assertNotSentTo($runnerUp, PhotoCompetitionWonNotification::class);
    }

    public function test_current_endpoint_does_not_show_a_stale_winner_from_an_older_competition(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => [500]]
        );

        $olderCompetition = PhotoCompetition::create([
            'starts_at' => now()->subWeeks(2),
            'ends_at' => now()->subWeeks(2)->addDays(4),
            'status' => PhotoCompetition::STATUS_ENDED,
        ]);
        $olderPhoto = $olderCompetition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/older-winner.jpg',
        ]);
        $olderCompetition->winners()->create([
            'photo_id' => $olderPhoto->id,
            'user_id' => $olderPhoto->user_id,
            'position' => 1,
            'prize_amount' => 500,
        ]);

        // The just-ended competition has zero entries, so it has no winner
        // at all — this must not fall back to showing the older winner.
        PhotoCompetition::create([
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->subWeek()->addDays(4),
            'status' => PhotoCompetition::STATUS_ENDED,
        ]);

        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/photos/current');

        $response->assertOk()->assertJsonPath('data', null);
    }

    public function test_current_endpoint_returns_winner_photos_after_competition_ends(): void
    {
        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => [500, 300]]
        );

        $this->artisan('app:start-photo-competition');
        $competition = PhotoCompetition::first();

        $secondPlace = $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/second.jpg',
            'likes_count' => 3,
        ]);
        $firstPlace = $competition->photos()->create([
            'user_id' => User::factory()->create()->id,
            'disk' => 'public',
            'path' => 'photos/first.jpg',
            'likes_count' => 5,
        ]);

        $this->artisan('app:end-photo-competition');

        $response = $this->actingAs(User::factory()->create())
            ->getJson('/api/photos/current');

        $response->assertOk()
            ->assertJsonPath('data.status', PhotoCompetition::STATUS_ENDED)
            ->assertJsonPath('data.photos.0.id', $firstPlace->id)
            ->assertJsonPath('data.photos.0.isWinner', true)
            ->assertJsonPath('data.photos.0.position', 1)
            ->assertJsonPath('data.photos.1.id', $secondPlace->id)
            ->assertJsonPath('data.photos.1.isWinner', false)
            ->assertJsonPath('data.photos.1.position', 2)
            ->assertJsonCount(2, 'data.photos')
            ->assertJsonPath('nextStartsAt', fn($value) => $value !== null);
    }

    public function test_discover_endpoint_only_returns_photos_from_ended_competitions(): void
    {
        $this->artisan('app:start-photo-competition');
        $activeCompetition = PhotoCompetition::first();
        $author = User::factory()->create();

        $activeCompetition->photos()->create([
            'user_id' => $author->id,
            'disk' => 'public',
            'path' => 'photos/active.jpg',
        ]);

        $endedCompetition = PhotoCompetition::create([
            'starts_at' => now()->subWeek(),
            'ends_at' => now()->subWeek()->addDays(4),
            'status' => PhotoCompetition::STATUS_ENDED,
        ]);
        $endedPhoto = $endedCompetition->photos()->create([
            'user_id' => $author->id,
            'disk' => 'public',
            'path' => 'photos/ended.jpg',
        ]);

        $response = $this->getJson('/api/photos/discover');

        $response->assertOk()
            ->assertJsonCount(1, 'data')
            ->assertJsonPath('data.0.id', $endedPhoto->id);
    }

    public function test_weekly_winners_returns_each_ended_weeks_first_place_latest_first(): void
    {
        $this->artisan('app:start-photo-competition');
        $activeCompetition = PhotoCompetition::first();
        $author = User::factory()->create();

        $competitionEndedWeeksAgo = fn(int $weeks) => PhotoCompetition::create([
            'starts_at' => now()->subWeeks($weeks),
            'ends_at' => now()->subWeeks($weeks)->addDays(4),
            'status' => PhotoCompetition::STATUS_ENDED,
        ]);

        $placePhoto = function (PhotoCompetition $competition, int $position) use ($author): Photo {
            $photo = $competition->photos()->create([
                'user_id' => $author->id,
                'disk' => 'public',
                'path' => "photos/{$competition->id}-{$position}.jpg",
            ]);

            PhotoCompetitionWinner::factory()->create([
                'competition_id' => $competition->id,
                'photo_id' => $photo->id,
                'user_id' => $author->id,
                'position' => $position,
            ]);

            return $photo;
        };

        $olderWinner = $placePhoto($competitionEndedWeeksAgo(2), 1);
        $latestCompetition = $competitionEndedWeeksAgo(1);
        $latestWinner = $placePhoto($latestCompetition, 1);
        $placePhoto($latestCompetition, 2);
        $placePhoto($activeCompetition, 1);

        $this->getJson('/api/photos/weekly-winners')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.id', $latestWinner->id)
            ->assertJsonPath('data.1.id', $olderWinner->id)
            ->assertJsonPath('data.0.isWinner', true);
    }

    public function test_leaderboard_ranks_users_by_first_places_then_second_places(): void
    {
        $viewer = User::factory()->create();
        $oneFirst = User::factory()->create();
        $oneFirstTwoSeconds = User::factory()->create();
        $oneFirstOneSecond = User::factory()->create();
        $twoFirsts = User::factory()->create();
        $neverPlaced = User::factory()->create();
        $seed = User::factory()->create(['is_seed' => true]);

        foreach ([$oneFirst, $oneFirstTwoSeconds, $oneFirstOneSecond, $twoFirsts, $neverPlaced, $seed] as $user) {
            Photo::factory()->create(['user_id' => $user->id]);
        }

        $place = fn(User $user, int $position) => PhotoCompetitionWinner::factory()->create([
            'user_id' => $user->id,
            'photo_id' => $user->photos()->value('id'),
            'position' => $position,
        ]);

        $place($oneFirst, 1);
        $place($oneFirstTwoSeconds, 1);
        $place($oneFirstTwoSeconds, 2);
        $place($oneFirstTwoSeconds, 2);
        $place($oneFirstOneSecond, 1);
        $place($oneFirstOneSecond, 2);
        $place($twoFirsts, 1);
        $place($twoFirsts, 1);
        $place($seed, 1);
        $place($seed, 1);
        $place($seed, 1);

        $response = $this->actingAs($viewer)->getJson('/api/leaderboard');

        // Seed accounts rank like anyone else. The viewer never posted, so
        // they don't appear.
        $response->assertOk()
            ->assertJsonCount(6, 'data')
            ->assertJsonPath('data.0.userId', $seed->id)
            ->assertJsonPath('data.1.userId', $twoFirsts->id)
            ->assertJsonPath('data.2.userId', $oneFirstTwoSeconds->id)
            ->assertJsonPath('data.3.userId', $oneFirstOneSecond->id)
            ->assertJsonPath('data.4.userId', $oneFirst->id)
            ->assertJsonPath('data.5.userId', $neverPlaced->id)
            ->assertJsonPath('data.0.rank', 1)
            ->assertJsonPath('data.2.placements.1', 2)
            ->assertJsonPath('data.5.placements.0', 0)
            ->assertJsonMissingPath('data.0.email');
    }

    public function test_spend_leaderboard_ranks_paying_users_by_total_spent_without_showing_amounts(): void
    {
        $viewer = User::factory()->create();
        $bigSpender = User::factory()->create();
        $smallSpender = User::factory()->create();
        $unpaid = User::factory()->create();

        PhotoSlotPurchase::factory()
            ->paid()
            ->create(['user_id' => $bigSpender->id, 'amount' => 100]);
        PhotoPurchase::factory()
            ->paid()
            ->create(['buyer_id' => $bigSpender->id, 'amount' => 200]);
        PhotoSlotPurchase::factory()
            ->paid()
            ->extraPhoto()
            ->create(['user_id' => $smallSpender->id, 'amount' => 250]);
        PhotoSlotPurchase::factory()
            ->create(['user_id' => $unpaid->id, 'amount' => 1000]);
        PhotoPurchase::factory()
            ->create(['buyer_id' => $unpaid->id, 'amount' => 1000]);

        $this->actingAs($viewer)
            ->getJson('/api/leaderboard?by=spend')
            ->assertOk()
            ->assertJsonCount(2, 'data')
            ->assertJsonPath('data.0.userId', $bigSpender->id)
            ->assertJsonPath('data.0.rank', 1)
            ->assertJsonPath('data.0.placements', null)
            ->assertJsonPath('data.1.userId', $smallSpender->id)
            ->assertJsonMissingPath('data.0.total_spent')
            ->assertJsonMissingPath('data.0.totalSpent');

        $this->actingAs($viewer)
            ->getJson('/api/leaderboard?by=likes')
            ->assertJsonValidationErrors('by');
    }
}
