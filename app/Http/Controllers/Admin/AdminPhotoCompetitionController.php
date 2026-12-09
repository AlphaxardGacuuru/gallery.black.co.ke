<?php

namespace App\Http\Controllers\Admin;

use App\Console\Commands\PostSeedLikes;
use App\Console\Commands\PostSeedPhotos;
use App\Http\Controllers\Controller;
use App\Http\Services\KopokopoTransferService;
use App\Http\Services\MPESATransactionService;
use App\Models\Photo;
use App\Models\PhotoCompetition;
use App\Models\PhotoCompetitionWinner;
use App\Models\PhotoLike;
use App\Models\PhotoSlotPurchase;
use App\Models\Setting;
use Database\Seeders\SeedUserSeeder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Illuminate\Validation\ValidationException;
use Throwable;

class AdminPhotoCompetitionController extends Controller
{
    public function __construct(
        protected KopokopoTransferService $kopokopoTransferService,
        protected MPESATransactionService $mpesaTransactionService,
    ) {
        //
    }

    /**
     * Stats overview, the active competition, and the configurable prize
     * tiers/schedule. The full competition history is paginated separately
     * via recent() so paging through it doesn't refetch all of this too.
     */
    public function index(): JsonResponse
    {
        $current = PhotoCompetition::active()->withCount('photos')->first();

        // Seed accounts, their photos and their likes are left out so the
        // stats only reflect real activity.
        $totals = [
            'totalCompetitions' => PhotoCompetition::query()->count(),
            'totalPhotos' => Photo::query()->real()->count(),
            'totalLikes' => PhotoLike::realCount(),
            // Paid extra entries and extra photos per post, combined.
            'totalSlotPurchases' => PhotoSlotPurchase::query()
                ->where('status', PhotoSlotPurchase::STATUS_PAID)
                ->whereHas('user', fn($query) => $query->real())
                ->count(),
        ];

        return response()->json([
            'data' => [
                'current' => $current ? [
                    'id' => $current->id,
                    'endsAt' => $current->ends_at,
                    'photosCount' => $current->photos_count,
                ] : null,
                'totals' => $totals,
                'prizeTiers' => PhotoCompetition::prizeTiers(),
                'schedule' => PhotoCompetition::schedule(),
                'extraSlot' => PhotoCompetition::extraSlotSettings(),
                'extraPhoto' => PhotoCompetition::extraPhotoSettings(),
                'photoSale' => Photo::saleSettings(),
                'seedPosters' => PostSeedPhotos::posterCount(),
                'seedPhotosPerPoster' => PostSeedPhotos::photosPerPoster(),
                'seedLikes' => PostSeedLikes::likeSettings(),
            ],
        ]);
    }

    /**
     * Paginated competition history, most recent first, each with its
     * ranked winners (however many positions were actually paid out).
     */
    public function recent(Request $request): JsonResponse
    {
        $competitions = PhotoCompetition::query()
            ->withCount('photos')
            ->with('winners.user')
            ->latest('starts_at')
            ->paginate($request->integer('per_page', 10));

        return response()->json([
            'data' => $competitions->getCollection()->map(fn(PhotoCompetition $competition) => [
                'id' => $competition->id,
                'startsAt' => $competition->starts_at,
                'endsAt' => $competition->ends_at,
                'status' => $competition->status,
                'photosCount' => $competition->photos_count,
                'winners' => $competition->winners->map(fn(PhotoCompetitionWinner $winner) => [
                    'id' => $winner->id,
                    'position' => $winner->position,
                    'userName' => $winner->user?->name,
                    'userPhone' => $winner->user?->phone,
                    'isSeed' => (bool) $winner->user?->is_seed,
                    'prizeAmount' => $winner->prize_amount,
                    'prizePaidAt' => $winner->prize_paid_at,
                    'kopokopoReference' => $winner->kopokopo_reference,
                ])->values(),
                'payoutTotals' => $competition->payoutTotals(),
            ]),
            'meta' => [
                'current_page' => $competitions->currentPage(),
                'last_page' => $competitions->lastPage(),
                'total' => $competitions->total(),
            ],
        ]);
    }

    /**
     * Paginated history of extra-slot purchase attempts (pending, paid, and
     * failed), most recent first, each with the buyer and the week they
     * bought into.
     */
    public function slotPurchases(Request $request): JsonResponse
    {
        $purchases = PhotoSlotPurchase::query()
            ->with(['user', 'competition'])
            ->latest('created_at')
            ->paginate($request->integer('per_page', 10));

        return response()->json([
            'data' => $purchases->getCollection()->map(fn(PhotoSlotPurchase $purchase) => [
                'id' => $purchase->id,
                'userName' => $purchase->user?->name,
                'userPhone' => $purchase->user?->phone,
                'competitionStartsAt' => $purchase->competition?->starts_at,
                'type' => $purchase->type,
                'amount' => $purchase->amount,
                'status' => $purchase->status,
                // M-Pesa's own words for why the payment didn't go through
                // (e.g. "Request Cancelled by user."), null when it hasn't
                // failed or the reason wasn't recorded.
                'failureReason' => $purchase->failure_reason,
                'createdAt' => $purchase->created_at,
                'paidAt' => $purchase->paid_at,
            ])->values(),
            'meta' => [
                'current_page' => $purchases->currentPage(),
                'last_page' => $purchases->lastPage(),
                'total' => $purchases->total(),
            ],
        ]);
    }

    /**
     * Set the KES prize for each of the top 10 positions, used going
     * forward by every future EndPhotoCompetition run.
     */
    public function updatePrizeTiers(Request $request): JsonResponse
    {
        $data = $request->validate([
            'prizeTiers' => 'required|array|min:1|max:10',
            'prizeTiers.*' => 'required|integer|min:0',
        ]);

        $tiers = array_pad(array_slice($data['prizeTiers'], 0, 10), 10, 0);

        Setting::query()->updateOrCreate(
            ['key' => 'photo_prize_tiers'],
            ['value' => $tiers]
        );

        return response()->json(['data' => ['prizeTiers' => $tiers]]);
    }

    /**
     * Toggle whether users can buy an extra photo-submission slot, and set
     * its KES price.
     */
    public function updateExtraSlot(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'price' => 'required|integer|min:0',
        ]);

        Setting::query()->updateOrCreate(
            ['key' => 'photo_extra_slot'],
            ['value' => $data]
        );

        return response()->json(['data' => $data]);
    }

    /**
     * Toggle whether users can buy additional photo slots on a single
     * entry, and set the KES price per slot.
     */
    public function updateExtraPhoto(Request $request): JsonResponse
    {
        $data = $request->validate([
            'enabled' => 'required|boolean',
            'price' => 'required|integer|min:0',
        ]);

        Setting::query()->updateOrCreate(
            ['key' => 'photo_extra_photo'],
            ['value' => $data]
        );

        return response()->json(['data' => $data]);
    }

    /**
     * Set how many seed users post photos each competition, see
     * PostSeedPhotos::posters(), and how many photos each of them posts.
     */
    public function updateSeedPosters(Request $request): JsonResponse
    {
        $data = $request->validate([
            'count' => ['required', 'integer', 'min:0', 'max:' . count(SeedUserSeeder::NAMES)],
            'photosPerPoster' => ['required', 'integer', 'min:0', 'max:' . PostSeedPhotos::MAX_PHOTOS_PER_POSTER],
        ]);

        Setting::query()
            ->updateOrCreate(['key' => PostSeedPhotos::SETTING_POSTERS], ['value' => $data['count']]);
        Setting::query()
            ->updateOrCreate(['key' => PostSeedPhotos::SETTING_PHOTOS_PER_POSTER], ['value' => $data['photosPerPoster']]);

        return response()->json([
            'data' => [
                'seedPosters' => $data['count'],
                'seedPhotosPerPoster' => $data['photosPerPoster'],
            ],
        ]);
    }

    /**
     * Set how many seed likes real and seed photos get each competition,
     * see PostSeedLikes::likeSettings(). Each seed user likes a photo once,
     * so neither can be more than there are seed users.
     */
    public function updateSeedLikes(Request $request): JsonResponse
    {
        $data = $request->validate([
            'realPhoto' => ['required', 'integer', 'min:0', 'max:' . count(SeedUserSeeder::NAMES)],
            // A seed user doesn't like their own photo.
            'seedPhoto' => ['required', 'integer', 'min:0', 'max:' . (count(SeedUserSeeder::NAMES) - 1)],
        ]);

        Setting::query()
            ->updateOrCreate(['key' => PostSeedLikes::SETTING_LIKES], ['value' => $data]);

        return response()->json(['data' => ['seedLikes' => $data]]);
    }

    /**
     * Set the weekly start/end day and time used by the scheduler to open
     * and close future competitions.
     */
    public function updateSchedule(Request $request): JsonResponse
    {
        $data = $request->validate([
            'startDay' => 'required|integer|min:0|max:6',
            'startTime' => 'required|date_format:H:i',
            'endDay' => 'required|integer|min:0|max:6',
            'endTime' => 'required|date_format:H:i',
        ]);

        $startMinuteOfWeek = $data['startDay'] * 1440 + $this->minutesFromTime($data['startTime']);
        $endMinuteOfWeek = $data['endDay'] * 1440 + $this->minutesFromTime($data['endTime']);

        if ($endMinuteOfWeek <= $startMinuteOfWeek) {
            throw ValidationException::withMessages([
                'endDay' => 'The competition must end after it starts.',
            ]);
        }

        foreach ([
            'photo_competition_start_day' => $data['startDay'],
            'photo_competition_start_time' => $data['startTime'],
            'photo_competition_end_day' => $data['endDay'],
            'photo_competition_end_time' => $data['endTime'],
        ] as $key => $value) {
            Setting::query()->updateOrCreate(['key' => $key], ['value' => $value]);
        }

        return response()->json(['data' => PhotoCompetition::schedule()]);
    }

    /**
     * Directly edit the currently active competition's end time — for
     * extending/shortening this week's challenge without waiting for the
     * scheduler.
     */
    public function updateActive(Request $request): JsonResponse
    {
        $competition = PhotoCompetition::active()->withCount('photos')->first();

        if (! $competition) {
            throw ValidationException::withMessages([
                'endsAt' => 'There is no active competition to edit.',
            ]);
        }

        $data = $request->validate([
            'endsAt' => 'required|date|after:' . $competition->starts_at,
        ]);

        $competition->update(['ends_at' => $data['endsAt']]);

        return response()->json([
            'data' => [
                'id' => $competition->id,
                'endsAt' => $competition->ends_at,
                'photosCount' => $competition->photos_count,
            ],
        ]);
    }

    /**
     * Pay one position's prize to its winning photo's submitter via
     * Kopokopo M-Pesa.
     */
    public function payWinner(PhotoCompetitionWinner $winner): JsonResponse
    {
        [$status, $message, $data] = $this->kopokopoTransferService->payWinner($winner);

        return response()->json([
            'status' => $status,
            'message' => $message,
            'data' => $status ? ['kopokopoReference' => $winner->fresh()->kopokopo_reference] : $data,
        ]);
    }

    /**
     * Pay every outstanding prize in $competition at once, one transfer per
     * person. It counts as a success when at least one transfer went out;
     * anyone skipped is listed in the message.
     */
    public function payWinners(PhotoCompetition $competition): JsonResponse
    {
        ['paid' => $paid, 'amount' => $amount, 'failed' => $failed] = $this->kopokopoTransferService->payWinners($competition);

        $skipped = collect($failed)
            ->map(fn(array $failure) => "{$failure['name']}: {$failure['message']}")
            ->implode('. ');

        return response()->json([
            'status' => $paid > 0,
            'message' => match (true) {
                $paid === 0 && $failed === [] => 'There are no outstanding prizes to pay',
                $paid === 0 => "Couldn't pay anyone. {$skipped}",
                default => 'Sent KES ' . number_format($amount) . " to {$paid} " . str('winner')->plural($paid) . ', awaiting confirmation from Kopokopo',
            },
            'data' => [
                'paid' => $paid,
                'amount' => $amount,
                'failed' => $failed,
            ],
        ]);
    }

    /**
     * STK push the admin's wallet number for exactly what this competition's
     * outstanding prizes and transfer fees come to, so the Kopokopo balance
     * covers the payouts. The amount is worked out here, not sent by the
     * browser.
     */
    public function loadWallet(Request $request, PhotoCompetition $competition): JsonResponse
    {
        $competition->load('winners.user');
        $total = $competition->payoutTotals()['total'];

        if ($total < 1) {
            return response()->json([
                'status' => false,
                'message' => 'There are no outstanding prizes to load the wallet for',
            ]);
        }

        $request->merge(['amount' => $total]);

        try {
            [$status, $message, $data] = $this->mpesaTransactionService->stkPush($request, config('admin.wallet_phone'));
        } catch (Throwable $e) {
            report($e);

            [$status, $message, $data] = ['error', "Kopokopo couldn't be reached: {$e->getMessage()}", null];
        }

        // stkPush() only says "Request Failed", so the admin sees (and the
        // log keeps) Kopokopo's own reason instead.
        if ($status !== 'success') {
            Log::warning('Loading the Kopokopo wallet failed', [
                'competition' => $competition->id,
                'amount' => $total,
                'response' => $data,
            ]);
        }

        return response()->json([
            'status' => $status === 'success',
            'message' => $status === 'success'
                ? 'KES ' . number_format($total) . ' requested on ' . config('admin.wallet_phone')
                : data_get($data, 'data.errorMessage', $message),
            'data' => ['amount' => $total],
        ]);
    }

    private function minutesFromTime(string $time): int
    {
        [$hours, $minutes] = array_map('intval', explode(':', $time));

        return $hours * 60 + $minutes;
    }
}
