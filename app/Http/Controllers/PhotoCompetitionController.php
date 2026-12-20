<?php

namespace App\Http\Controllers;

use App\Http\Resources\LeaderboardEntryResource;
use App\Http\Resources\PhotoCompetitionResource;
use App\Http\Resources\PhotoResource;
use App\Http\Services\PhotoCompetitionService;
use App\Http\Services\PhotoPurchaseService;
use App\Models\Photo;
use App\Models\PhotoCompetition;
use App\Services\LeaderboardChallengeService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class PhotoCompetitionController extends Controller
{
    public function __construct(protected PhotoCompetitionService $photoCompetitionService)
    {
        // 
    }

    /**
     * The active competition and its photos, most-liked first.
     */
    public function current(Request $request): JsonResponse
    {
        $state = $this->photoCompetitionService->currentState($request);

        return response()->json([
            'data' => $state['competition'] ? new PhotoCompetitionResource($state['competition']) : null,
            'nextStartsAt' => $state['nextStartsAt'],
            'prizeTiers' => $state['prizeTiers'],
            'extraSlot' => $state['extraSlot'],
            'extraPhoto' => $state['extraPhoto'],
        ]);
    }

    /**
     * Which optional, admin-switchable features are on right now, so the
     * public welcome page only advertises what visitors can actually use.
     * Public: carries no per-user state.
     */
    public function features(): JsonResponse
    {
        $offered = fn(array $setting) => $setting['enabled'] && $setting['price'] > 0;

        return response()->json([
            'data' => [
                'photoSales' => $offered(Photo::saleSettings()),
                'extraEntry' => $offered(PhotoCompetition::extraSlotSettings()),
                'extraPhotos' => $offered(PhotoCompetition::extraPhotoSettings()),
                'maxPhotosPerEntry' => Photo::MAX_IMAGES_PER_ENTRY,
            ],
        ]);
    }

    /**
     * Discovery grid: photos from ended competitions, latest first.
     */
    public function discover(Request $request): JsonResponse
    {
        $photos = $this->photoCompetitionService->discover($request);

        return response()->json([
            'data' => PhotoResource::collection($photos),
            'sale' => PhotoPurchaseService::publicSaleSettings(),
            'meta' => [
                'current_page' => $photos->currentPage(),
                'last_page' => $photos->lastPage(),
            ],
        ]);
    }

    /**
     * The winning photo of each past week, latest first, for the strip at
     * the top of Discover.
     */
    public function weeklyWinners(Request $request): JsonResponse
    {
        $photos = $this->photoCompetitionService->weeklyWinners($request);

        return response()->json([
            'data' => PhotoResource::collection($photos),
        ]);
    }

    /**
     * Users who have posted, ranked by how often they placed 1st, then 2nd,
     * etc. With ?by=spend, users who have paid for something, ranked by how
     * much. The placements leaderboard also carries the monthly prizes its
     * top places win when the month ends (see LeaderboardChallengeService).
     */
    public function leaderboard(Request $request): JsonResponse
    {
        $by = $request->validate([
            'by' => ['nullable', 'in:placements,spend'],
        ])['by'] ?? 'placements';

        $users = $by === 'spend'
            ? $this->photoCompetitionService->spendLeaderboard()
            : $this->photoCompetitionService->leaderboard();

        return response()->json([
            'data' => $users->getCollection()->values()->map(
                fn($user, int $index) => new LeaderboardEntryResource($user, $users->firstItem() + $index)
            ),
            'meta' => [
                'current_page' => $users->currentPage(),
                'last_page' => $users->lastPage(),
                ...$by === 'placements' ? [
                    'prizeTiers' => LeaderboardChallengeService::prizeTiers(),
                    'monthEndsAt' => now()->endOfMonth()->toIso8601String(),
                ] : [],
            ],
        ]);
    }
}
