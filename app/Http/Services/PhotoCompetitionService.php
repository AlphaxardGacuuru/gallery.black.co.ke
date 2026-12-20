<?php

namespace App\Http\Services;

use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\Request;
use Illuminate\Pagination\LengthAwarePaginator;
use Illuminate\Support\Collection;
use App\Models\Photo;
use App\Models\PhotoCompetition;
use App\Models\PhotoCompetitionWinner;
use App\Models\PhotoPurchase;
use App\Models\PhotoSlotPurchase;
use App\Models\User;
use App\Services\LeaderboardService;
use Illuminate\Support\Facades\DB;

class PhotoCompetitionService extends Service
{
	/**
	 * Everything the compete page needs: the current competition (active, or
	 * the latest ended one with winners), when the next one starts if none
	 * is running, the prize tiers, and this viewer's extra-slot state.
	 *
	 * @return array{competition: ?PhotoCompetition, nextStartsAt: ?string, prizeTiers: array, extraSlot: array, extraPhoto: array}
	 */
	public function currentState(Request $request): array
	{
		$competition = $this->current($request);
		$isActive = $competition?->status === PhotoCompetition::STATUS_ACTIVE;

		return [
			'competition' => $competition,
			'nextStartsAt' => $isActive ? null : PhotoCompetition::nextScheduledStart()->toIso8601String(),
			'prizeTiers' => PhotoCompetition::prizeTiers(),
			'extraSlot' => $this->extraSlotState($isActive ? $competition : null, $request),
			'extraPhoto' => $this->extraPhotoState($isActive ? $competition : null, $request),
		];
	}

	public function current(Request $request): ?PhotoCompetition
	{
		$active = PhotoCompetition::active()
			->with(['photos' => function ($query) use ($request) {
				$query->with(['user', 'images'])
					->withLikedByViewer($request->user())
					->withBookmarkedByViewer($request->user())
					->orderByDesc('likes_count')
					->orderBy('created_at');
			}])
			->first();

		if ($active) {
			return $active;
		}

		return $this->mostRecentlyEnded($request);
	}

	/**
	 * The most recently ended competition, with its ranked winner photos
	 * loaded — kept on the compete page (with the winner treatment) until
	 * the next competition starts and takes over as the active one.
	 *
	 * Deliberately looks at the single latest-ended competition, not just
	 * the latest one that happens to have winners — a winnerless week (no
	 * entries, or every tier is unpaid) must show nothing rather than
	 * falling back to an older competition's winner, which would dangle a
	 * stale photo on the compete page well past when it actually won.
	 */
	protected function mostRecentlyEnded(Request $request): ?PhotoCompetition
	{
		$ended = PhotoCompetition::query()
			->where('status', PhotoCompetition::STATUS_ENDED)
			->latest('ends_at')
			->first();

		if (! $ended) {
			return null;
		}

		$winnerPhotoIds = $ended
			->winners()
			->pluck('photo_id')
			->filter()
			->values();

		if ($winnerPhotoIds->isEmpty()) {
			return null;
		}

		$photos = Photo::query()
			->whereIn('id', $winnerPhotoIds)
			->with(['user', 'images'])
			->withLikedByViewer($request->user())
			->withBookmarkedByViewer($request->user())
			->withIsWinner()
			->get()
			->sortBy(fn(Photo $photo) => $winnerPhotoIds->search($photo->id))
			->values();

		$ended->setRelation('photos', $photos);

		return $ended;
	}

	/**
	 * The extra-slot feature's global on/off + price, plus (only once a
	 * competition is active and someone is signed in) this viewer's own
	 * purchase state for it.
	 */
	protected function extraSlotState(?PhotoCompetition $activeCompetition, Request $request): array
	{
		$settings = PhotoCompetition::extraSlotSettings();

		$state = [
			'enabled' => $settings['enabled'],
			'price' => $settings['price'],
			'hasPaidExtraSlot' => false,
			'pendingPurchaseId' => null,
		];

		if (! $activeCompetition || ! $request->user()) {
			return $state;
		}

		$purchase = PhotoSlotPurchase::ofType(PhotoSlotPurchase::TYPE_EXTRA_ENTRY)
			->where('competition_id', $activeCompetition->id)
			->where('user_id', $request->user()->id)
			->latest('created_at')
			->first();

		if ($purchase) {
			$state['hasPaidExtraSlot'] = $purchase->status === PhotoSlotPurchase::STATUS_PAID;
			$state['pendingPurchaseId'] = $purchase->status === PhotoSlotPurchase::STATUS_PENDING
				&& $purchase->created_at->greaterThanOrEqualTo(now()->subMinutes(PhotoSlotPurchase::PENDING_TTL_MINUTES))
				? $purchase->id
				: null;
		}

		return $state;
	}

	/**
	 * The extra-photo feature's global on/off + price, plus (only once a
	 * competition is active and someone is signed in) how many slots this viewer has already paid
	 * for and the resulting cap on how many photos they can attach.
	 */
	protected function extraPhotoState(?PhotoCompetition $activeCompetition, Request $request): array
	{
		$settings = PhotoCompetition::extraPhotoSettings();

		$state = [
			'enabled' => $settings['enabled'],
			'price' => $settings['price'],
			'paidPhotoSlotsCount' => 0,
			'pendingPurchaseId' => null,
			'maxPhotos' => 1,
			'maxPhotosCap' => Photo::MAX_IMAGES_PER_ENTRY,
		];

		if (! $activeCompetition || ! $request->user()) {
			return $state;
		}

		$userId = $request->user()->id;

		$state['paidPhotoSlotsCount'] = PhotoSlotPurchase::paidExtraPhotoCount($activeCompetition->id, $userId);
		$state['maxPhotos'] = Photo::maxImagesFor($activeCompetition->id, $userId);

		$pendingPurchase = PhotoSlotPurchase::ofType(PhotoSlotPurchase::TYPE_EXTRA_PHOTO)
			->where('competition_id', $activeCompetition->id)
			->where('user_id', $userId)
			->freshPending()
			->latest('created_at')
			->first();

		$state['pendingPurchaseId'] = $pendingPurchase?->id;

		return $state;
	}

	/**
	 * Discovery grid: photos from ended competitions, latest first.
	 */
	public function discover(Request $request): LengthAwarePaginator
	{
		$photos = Photo::query()
			->whereHas('competition', fn($query) => $query->where('status', PhotoCompetition::STATUS_ENDED))
			->with(['user', 'images', 'competition'])
			->withLikedByViewer($request->user())
			->withPurchasedByViewer($request->user())
			->withBookmarkedByViewer($request->user())
			->withIsWinner()
			->latest('created_at')
			->paginate(30);

		return $photos;
	}

	/**
	 * The 1st-place photo of every ended competition, one per week, latest
	 * week first. Shown as the strip across the top of Discover.
	 */
	public function weeklyWinners(Request $request): Collection
	{
		return Photo::query()
			->whereIn(
				'id',
				PhotoCompetitionWinner::query()
					->select('photo_id')
					->where('position', 1)
			)
			->whereHas('competition', fn($query) => $query->where('status', PhotoCompetition::STATUS_ENDED))
			->with(['user', 'images', 'competition'])
			->withLikedByViewer($request->user())
			->withPurchasedByViewer($request->user())
			->withBookmarkedByViewer($request->user())
			->withIsWinner()
			->orderByDesc(
				PhotoCompetition::query()
					->select('ends_at')
					->whereColumn('id', 'photos.competition_id')
			)
			->get();
	}

	/**
	 * Highest placement a leaderboard counts (prize tiers stop at 10).
	 */
	public const LEADERBOARD_POSITIONS = LeaderboardService::POSITIONS;

	/**
	 * Every user who has posted (seed accounts included), ranked by their placements: most 1st
	 * places first, ties broken by most 2nd places, then 3rd, and so on.
	 * Anyone still tied falls back to how many photos they've posted.
	 */
	public function leaderboard(): LengthAwarePaginator
	{
		return $this->leaderboardQuery()
			->paginate(50);
	}

	/**
	 * Everyone who has paid for something, most spent first: extra entries,
	 * extra photos and photos bought. Phone change fees are left out, since
	 * paying one shows the account was flagged. Only the order is shown, never
	 * the amounts.
	 */
	public function spendLeaderboard(): LengthAwarePaginator
	{
		$payments = PhotoSlotPurchase::query()
			->select('user_id', 'amount')
			->where('status', PhotoSlotPurchase::STATUS_PAID)
			->unionAll(
				PhotoPurchase::query()
					->select('buyer_id as user_id', 'amount')
					->paid()
			);

		$totals = DB::query()
			->fromSub($payments, 'payments')
			->select('user_id')
			->selectRaw('SUM(amount) AS total_spent')
			->groupBy('user_id');

		return User::query()
			->joinSub($totals, 'spend_totals', 'spend_totals.user_id', '=', 'users.id')
			->select('users.*')
			->withCount('photos')
			->orderByDesc('spend_totals.total_spent')
			->orderBy('users.id')
			->paginate(50);
	}

	/**
	 * $user's rank on the leaderboard (1-based), or null when they haven't
	 * posted and so aren't on it. Ranks every poster to find it, which is
	 * fine while there are only a few thousand.
	 */
	public function leaderboardPosition(User $user): ?int
	{
		$index = $this->leaderboardQuery()
			->toBase()
			->pluck('id')
			->search($user->id);

		return $index === false ? null : $index + 1;
	}

	protected function leaderboardQuery(): Builder
	{
		return LeaderboardService::query();
	}
}
