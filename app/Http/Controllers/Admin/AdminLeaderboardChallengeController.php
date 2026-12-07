<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Services\KopokopoTransferService;
use App\Models\LeaderboardChallengeWinner;
use App\Models\Setting;
use App\Services\LeaderboardChallengeService;
use App\Services\LeaderboardService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;

class AdminLeaderboardChallengeController extends Controller
{
    /** How many past months of winners the admin page lists. */
    public const MONTHS_SHOWN = 12;

    public function __construct(protected KopokopoTransferService $kopokopoTransferService)
    {
        //
    }

    /**
     * The monthly prizes, and each recent month's winners with whether
     * they've been paid.
     */
    public function index(): JsonResponse
    {
        return response()->json([
            'data' => [
                'prizeTiers' => LeaderboardChallengeService::prizeTiers(),
                'months' => LeaderboardChallengeWinner::query()
                    ->with('user:id,name,phone,is_seed')
                    ->where('month', '>=', now()->subMonths(self::MONTHS_SHOWN)->startOfMonth()->toDateString())
                    ->orderByDesc('month')
                    ->orderBy('position')
                    ->get()
                    ->groupBy(fn(LeaderboardChallengeWinner $winner) => $winner->month->format('Y-m'))
                    ->map(fn(Collection $winners, string $month) => [
                        'month' => $month,
                        'winners' => $winners
                            ->map(fn(LeaderboardChallengeWinner $winner) => [
                                'id' => $winner->id,
                                'position' => $winner->position,
                                'prizeAmount' => $winner->prize_amount,
                                'prizePaidAt' => $winner->prize_paid_at,
                                'kopokopoReference' => $winner->kopokopo_reference,
                                'userName' => $winner->user?->name,
                                'userPhone' => $winner->user?->phone,
                                'isSeed' => (bool) $winner->user?->is_seed,
                            ])
                            ->values(),
                    ])
                    ->values(),
            ],
        ]);
    }

    /**
     * Set the KES prize for 1st to 10th place. Applies from the month that's
     * running now, since past months are already finalized.
     */
    public function updatePrizeTiers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prizeTiers' => 'required|array|min:1|max:' . LeaderboardService::POSITIONS,
            'prizeTiers.*' => 'required|integer|min:0',
        ]);

        $tiers = array_pad(array_slice($data['prizeTiers'], 0, LeaderboardService::POSITIONS), LeaderboardService::POSITIONS, 0);

        Setting::query()
            ->updateOrCreate(['key' => LeaderboardChallengeService::SETTING_PRIZE_TIERS], ['value' => $tiers]);

        return response()->json(['data' => ['prizeTiers' => $tiers]]);
    }

    public function pay(LeaderboardChallengeWinner $winner): JsonResponse
    {
        [$status, $message, $data] = $this->kopokopoTransferService->payLeaderboardWinner($winner);

        return response()->json([
            'status' => $status,
            'message' => $message,
            'data' => $status ? ['kopokopoReference' => $winner->fresh()->kopokopo_reference] : $data,
        ]);
    }
}
