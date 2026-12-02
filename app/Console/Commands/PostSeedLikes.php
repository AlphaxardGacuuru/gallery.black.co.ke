<?php

namespace App\Console\Commands;

use App\Events\PhotoLikedEvent;
use App\Models\Photo;
use App\Models\PhotoCompetition;
use App\Models\PhotoLike;
use App\Models\Setting;
use App\Models\User;
use Carbon\CarbonInterface;
use Illuminate\Console\Attributes\Description;
use Illuminate\Console\Attributes\Signature;
use Illuminate\Console\Command;

#[Signature('app:post-seed-likes')]
#[Description('Has seed users like the active competition\'s photos, spread over the days it runs.')]
class PostSeedLikes extends Command
{
    /** Setting holding how many seed likes photos get, see likeSettings(). */
    public const SETTING_LIKES = 'seed_likes';

    /** Seed likes every real user's photo gets over a competition. */
    public const DEFAULT_LIKES_PER_PHOTO = 10;

    /** Seed likes a seed user's own photo gets over a competition. */
    public const DEFAULT_LIKES_PER_SEED_PHOTO = 30;

    /**
     * Runs every few minutes (routes/console.php) and gives each photo the
     * seed likes that have fallen due since the last run, so it's safe to
     * re-run and catches up after downtime.
     */
    public function handle(): int
    {
        $competition = PhotoCompetition::active()->first();

        if (! $competition) {
            return self::SUCCESS;
        }

        $settings = static::likeSettings();

        $given = $competition->photos()
            ->with('user')
            ->withCount(['likes as seed_likes_count' => fn($query) => $query->whereHas('user', fn($query) => $query->where('is_seed', true))])
            ->get()
            ->sum(fn(Photo $photo) => $this->likeDue($competition, $photo, $settings));

        if ($given > 0) {
            $this->components->info("Seed users gave {$given} likes.");
        }

        return self::SUCCESS;
    }

    /**
     * Add whichever of this photo's seed likes are due and not given yet,
     * from seed users in a random order who haven't liked it already.
     * Returns how many were added.
     */
    private function likeDue(PhotoCompetition $competition, Photo $photo, array $settings): int
    {
        $target = static::targetFor($photo, $settings);

        // range(0, -1) would give [0, -1], so a target of 0 gives none.
        $due = collect($target > 0 ? range(0, $target - 1) : [])
            ->filter(fn(int $index) => now()->greaterThanOrEqualTo(static::dueAt($competition, $photo, $index, $target)))
            ->count();

        $missing = $due - $photo->seed_likes_count;

        if ($missing <= 0) {
            return 0;
        }

        return User::query()
            ->where('is_seed', true)
            ->unflagged()
            ->whereKeyNot($photo->user_id)
            ->whereNotIn(
                'id',
                PhotoLike::query()
                    ->select('user_id')
                    ->where('photo_id', $photo->id)
            )
            ->inRandomOrder()
            ->limit($missing)
            ->get()
            ->each(fn(User $user) => $this->like($photo, $user))
            ->count();
    }

    /**
     * Same effect as a real like: counted, broadcast live, and the owner is
     * notified (PhotoLikedListener skips seed owners).
     */
    private function like(Photo $photo, User $user): void
    {
        $photo->likes()
            ->create(['user_id' => $user->id]);
        $photo->increment('likes_count');

        broadcast(new PhotoLikedEvent($photo, $user, source: PhotoLikedEvent::SOURCE_SEED));
    }

    /**
     * How many seed likes real and seed photos get over a competition, set
     * on the admin photo challenge page.
     *
     * @return array{realPhoto: int, seedPhoto: int}
     */
    public static function likeSettings(): array
    {
        $value = Setting::query()
            ->where('key', self::SETTING_LIKES)
            ->value('value');

        return [
            'realPhoto' => (int) ($value['realPhoto'] ?? self::DEFAULT_LIKES_PER_PHOTO),
            'seedPhoto' => (int) ($value['seedPhoto'] ?? self::DEFAULT_LIKES_PER_SEED_PHOTO),
        ];
    }

    /**
     * @param  array{realPhoto: int, seedPhoto: int}|null  $settings  likeSettings(), when already loaded
     */
    public static function targetFor(Photo $photo, ?array $settings = null): int
    {
        $settings ??= static::likeSettings();

        return $photo->user?->is_seed
            ? $settings['seedPhoto']
            : $settings['realPhoto'];
    }

    /**
     * When the photo's like at this index is due. The time from when the
     * photo was posted (or the competition started, if later) until
     * likesDeadline() is split into one equal slot per like, and each like
     * lands at a point in its slot that varies per photo, so likes trickle
     * in over the days instead of arriving in a burst.
     */
    public static function dueAt(PhotoCompetition $competition, Photo $photo, int $index, ?int $target = null): CarbonInterface
    {
        $target ??= static::targetFor($photo);
        $start = $photo->created_at->max($competition->starts_at);
        $window = max(0, $start->diffInSeconds(static::likesDeadline($competition, $start)));
        $slot = $window / max(1, $target);
        $offset = (crc32("{$photo->id}:{$index}") % 1000) / 1000;

        return $start
            ->copy()
            ->addSeconds((int) floor($slot * ($index + $offset)));
    }

    /**
     * Seed likes are all in a day before the competition ends (Thursday for
     * a Friday end), so the last day is decided by real likes. A photo
     * posted on that last day has no time left before it, so its likes are
     * spread over what's left of the competition instead.
     */
    public static function likesDeadline(PhotoCompetition $competition, CarbonInterface $start): CarbonInterface
    {
        $deadline = $competition->ends_at
            ->copy()
            ->subDay();

        return $deadline->greaterThan($start)
            ? $deadline
            : $competition->ends_at;
    }
}
