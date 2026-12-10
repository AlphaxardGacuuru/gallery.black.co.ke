<?php

namespace App\Http\Services;

use App\Events\KopokopoTransferRecordedEvent;
use App\Http\Resources\KopokopoTransferResource;
use App\Jobs\SendKopokopoTransferJob;
use App\Models\KopokopoTransfer;
use App\Models\PhotoCompetition;
use App\Models\LeaderboardChallengeWinner;
use App\Models\PhotoCompetitionWinner;
use App\Models\PhotoPurchase;
use App\Models\Referral;
use App\Models\User;
use Carbon\Carbon;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\DB;
use Kopokopo\SDK\K2;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Str;
use Throwable;

class KopokopoTransferService extends Service
{
    /**
     * What Kopokopo charges (KES) on top of each send_money payout, so the
     * wallet needs this much extra per transfer.
     */
    public const TRANSFER_FEE = 50;

    /**
     * Starts the placeholder reference a payout carries while its transfer
     * waits in the queue (see queueTransfer()).
     */
    public const QUEUED_REFERENCE_PREFIX = 'queued-';

    /*
     * Show All Transfers, or only those that paid one kind of payout
     */
    public function index(?string $type, int $perPage)
    {
        $kopokopoTransfers = KopokopoTransfer::with('user')
            ->when($type, fn ($query) => $query->ofType($type))
            ->latest('created_at')
            ->paginate($perPage);

        return KopokopoTransferResource::collection($kopokopoTransfers);
    }

    /*
     * Store a completed transfer from Kopokopo's send_money callback
     */
    public function store(Request $request)
    {
        // Get Data
        $kopokopoTransfer = $this->saveTransferPayload($request->input('data'));

        KopokopoTransferRecordedEvent::dispatch($kopokopoTransfer);

        return [true, "Payment Saved", $kopokopoTransfer];
    }

    /**
     * Reconcile unfinished transfers with Kopokopo and re-run settlement
     * handling for completed transfers already saved by a webhook.
     *
     * @return array{checked: int, polled: int, confirmed: int, errors: int}
     */
    public function reconcileTransfers(): array
    {
        $stats = ['checked' => 0, 'polled' => 0, 'confirmed' => 0, 'errors' => 0];
        $K2 = null;
        $accessToken = null;
        $authenticationFailed = false;

        KopokopoTransfer::query()
            ->whereNotNull('kopokopo_id')
            ->chunkById(100, function ($transfers) use (&$stats, &$K2, &$accessToken, &$authenticationFailed): void {
                foreach ($transfers as $transfer) {
                    if ($authenticationFailed) {
                        return;
                    }

                    $stats['checked']++;

                    if ($transfer->isConfirmedSuccess()) {
                        $this->normalizeTransferredStatus($transfer);
                        KopokopoTransferRecordedEvent::dispatch($transfer);
                        $stats['confirmed']++;

                        continue;
                    }

                    if ($transfer->isConfirmedFailure()) {
                        KopokopoTransferRecordedEvent::dispatch($transfer);

                        continue;
                    }

                    if ($K2 === null) {
                        $K2 = new K2(MPESATransactionService::config());
                        $tokenResponse = $K2->TokenService()->getToken();

                        if (($tokenResponse['status'] ?? null) !== 'success') {
                            Log::error('Could not authenticate with Kopokopo while reconciling transfers', $tokenResponse);
                            $stats['errors']++;
                            $authenticationFailed = true;

                            return;
                        }

                        $accessToken = $tokenResponse['data']['accessToken'];
                    }

                    $location = $transfer->kopokopo_location
                        ?: rtrim($K2->baseUrl, '/') . '/api/v2/send_money/' . rawurlencode($transfer->kopokopo_id);
                    $response = $K2->SendMoneyService()->getStatus([
                        'location' => $location,
                        'accessToken' => $accessToken,
                    ]);
                    $stats['polled']++;

                    if (($response['status'] ?? null) !== 'success' || ! is_array($response['data'] ?? null)) {
                        Log::warning('Kopokopo transfer status check failed', [
                            'kopokopo_id' => $transfer->kopokopo_id,
                            'response' => $response,
                        ]);
                        $stats['errors']++;

                        continue;
                    }

                    $statusData = $response['data'];
                    $attributes = $this->snakeCaseKeys($statusData);
                    $attributes['created_at'] ??= $transfer->kopokopo_created_at;
                    $attributes['metadata'] ??= $transfer->metadata ?? [];
                    $attributes['status'] ??= $transfer->status;
                    $attributes['transfer_batches'] ??= $transfer->transfer_batches ?? [];

                    $updatedTransfer = $this->saveTransferPayload(
                        ['id' => $statusData['id'] ?? $transfer->kopokopo_id, 'attributes' => $attributes],
                        $statusData['linkSelf'] ?? $location,
                    );

                    if ($updatedTransfer->isConfirmedSuccess()) {
                        KopokopoTransferRecordedEvent::dispatch($updatedTransfer);
                        $stats['confirmed']++;
                    } elseif ($updatedTransfer->isConfirmedFailure()) {
                        KopokopoTransferRecordedEvent::dispatch($updatedTransfer);
                    }
                }
            });

        return $stats;
    }

    /**
     * Persist the original Kopokopo status URL at initiation time so webhook
     * outages don't prevent the scheduled reconciler from checking it.
     */
    private function recordInitiatedTransfer(Request $request, string $location): void
    {
        $kopokopoId = $this->locationId($location);

        if ($kopokopoId === null) {
            Log::error('Kopokopo returned a transfer location without an ID', ['location' => $location]);

            return;
        }

        $transfer = KopokopoTransfer::firstOrNew(['kopokopo_id' => $kopokopoId]);
        $transfer->kopokopo_location = $location;

        if (! $transfer->exists) {
            $transfer->user_id = $request->input('userId', $this->id);
            $transfer->kopokopo_created_at = Carbon::now()->toIso8601String();
            $transfer->amount = $request->input('amount');
            $transfer->recipient_name = $request->input('recipientName');
            $transfer->recipient_phone = $this->normalizePhoneNumber($request->input('destinationReference'));
            $transfer->currency = 'KES';
            $transfer->status = 'Scheduled';
            $transfer->metadata = [
                'userId' => $request->input('userId', $this->id),
                'notes' => 'Transfer at ' . Carbon::now(),
            ];
        }

        $transfer->save();
    }

    /**
     * Save a common shape for webhook and polling payloads.
     *
     * @param  array{id: string, attributes: array<string, mixed>}  $payload
     */
    private function saveTransferPayload(array $payload, ?string $location = null): KopokopoTransfer
    {
        $attributes = $payload['attributes'];
        $destination = $attributes['destinations'][0] ?? [];
        $disbursement = $attributes['transfer_batches'][0]['disbursements'][0] ?? [];
        $values = [
            'user_id' => $attributes['metadata']['user_id'] ?? $attributes['metadata']['userId'] ?? null,
            'kopokopo_created_at' => $attributes['created_at'] ?? null,
            'amount' => $destination['amount'] ?? $disbursement['amount'] ?? null,
            'recipient_name' => $destination['nickname'] ?? $disbursement['nickname'] ?? null,
            'recipient_phone' => $destination['phone_number'] ?? $disbursement['phone_number'] ?? null,
            'currency' => $attributes['currency'] ?? null,
            'status' => $attributes['status'] ?? null,
            'errors' => $attributes['errors'] ?? null,
            'transfer_batches' => $attributes['transfer_batches'] ?? null,
            'metadata' => $attributes['metadata'] ?? null,
        ];

        if ($location !== null) {
            $values['kopokopo_location'] = $location;
        }

        $transfer = KopokopoTransfer::updateOrCreate(
            ['kopokopo_id' => $payload['id']],
            $values,
        );

        $this->normalizeTransferredStatus($transfer);

        return $transfer;
    }

    private function normalizeTransferredStatus(KopokopoTransfer $transfer): void
    {
        if ($transfer->hasOnlyTransferredDisbursements() && $transfer->status !== 'Transferred') {
            $transfer->status = 'Transferred';
            $transfer->save();
        }
    }

    /**
     * Convert SDK camelCase response keys into the webhook's snake_case shape.
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    private function snakeCaseKeys(array $data): array
    {
        $result = [];

        foreach ($data as $key => $value) {
            $result[Str::snake((string) $key)] = is_array($value)
                ? (array_is_list($value) ? array_map(fn ($item) => is_array($item) ? $this->snakeCaseKeys($item) : $item, $value) : $this->snakeCaseKeys($value))
                : $value;
        }

        return $result;
    }

    /**
     * Send a transfer from the queue, so the request doesn't wait on
     * Kopokopo. $mark gets a placeholder reference to put on whatever the
     * transfer pays for, which blocks a second payout straight away (the
     * "already in progress" checks below), and SendKopokopoTransferJob
     * swaps it for Kopokopo's reference, or clears it if the transfer is
     * rejected. $announce tells the recipient once Kopokopo accepts it.
     *
     * @param  array{destinationReference: string, amount: int|float, recipientName: string, description?: string}  $transfer
     * @return array{0: bool, 1: string, 2: string}
     */
    public function queueTransfer(array $transfer, ?Closure $mark = null, bool $announce = false): array
    {
        $placeholder = self::QUEUED_REFERENCE_PREFIX . Str::uuid();
        $job = new SendKopokopoTransferJob([...$transfer, 'userId' => $this->id], $placeholder, $announce);

        if ($mark) {
            $mark($placeholder);
        }

        // A queue that can't take the job would otherwise leave the payout
        // stuck "in progress".
        try {
            dispatch($job);
        } catch (Throwable $exception) {
            self::releaseReference($placeholder);

            throw $exception;
        }

        return [true, 'Transfer queued, awaiting confirmation from Kopokopo', $placeholder];
    }

    /**
     * Kopokopo accepted a queued transfer: move its payouts from the
     * placeholder to Kopokopo's reference, which the webhook then confirms.
     */
    public static function recordQueuedTransfer(string $placeholder, ?string $reference): void
    {
        PhotoCompetitionWinner::query()
            ->where('kopokopo_reference', $placeholder)
            ->update(['kopokopo_reference' => $reference]);

        LeaderboardChallengeWinner::query()
            ->where('kopokopo_reference', $placeholder)
            ->update(['kopokopo_reference' => $reference]);

        Referral::query()
            ->where('kopokopo_reference', $placeholder)
            ->update(['kopokopo_reference' => $reference]);

        Referral::query()
            ->where('photo_bonus_reference', $placeholder)
            ->update(['photo_bonus_reference' => $reference]);

        PhotoPurchase::query()
            ->where('payout_reference', $placeholder)
            ->update(['payout_reference' => $reference]);
    }

    /**
     * A transfer was rejected (before sending, or by Kopokopo's webhook):
     * clear the payouts it covered so they can be paid again.
     */
    public static function releaseReference(string $reference): void
    {
        PhotoCompetitionWinner::query()
            ->where('kopokopo_reference', $reference)
            ->whereNull('prize_paid_at')
            ->update(['kopokopo_reference' => null]);

        LeaderboardChallengeWinner::query()
            ->where('kopokopo_reference', $reference)
            ->whereNull('prize_paid_at')
            ->update(['kopokopo_reference' => null]);

        Referral::query()
            ->where('kopokopo_reference', $reference)
            ->whereNull('paid_at')
            ->update(['kopokopo_reference' => null, 'amount_paid' => null]);

        Referral::query()
            ->where('photo_bonus_reference', $reference)
            ->whereNull('photo_bonus_paid_at')
            ->update(['photo_bonus_reference' => null, 'photo_bonus_amount' => null]);

        PhotoPurchase::query()
            ->where('payout_reference', $reference)
            ->whereNull('payout_paid_at')
            ->update(['payout_reference' => null]);
    }

    /**
     * Send money (M-Pesa mobile wallet) via Kopokopo's SendMoneyService.
     * The recipient's phone number is normalized to Kopokopo's expected
     * "254XXXXXXXXX" format before the request is built.
     */
    public function initiateTransfer(Request $request)
    {
        $amount = $request->input('amount');
        $phoneNumber = $this->normalizePhoneNumber($request->input('destinationReference'));

        $K2 = new K2(MPESATransactionService::config());

        $tokenResponse = $K2->TokenService()->getToken();

        if (($tokenResponse['status'] ?? null) !== 'success') {
            return [
                false,
                $this->kopokopoErrorMessage($tokenResponse, 'Could not authenticate with Kopokopo'),
                $tokenResponse,
            ];
        }

        $accessToken = $tokenResponse['data']['accessToken'];

        $response = $K2->SendMoneyService()->sendMoney([
            'destinations' => [
                [
                    'type' => 'mobile_wallet',
                    'nickname' => $request->input('recipientName'),
                    'phoneNumber' => $phoneNumber,
                    'network' => 'Safaricom',
                    'amount' => $amount,
                    'description' => $request->input('description', 'Black Gallery challenge prize'),
                ],
            ],
            'currency' => 'KES',
            'metadata' => [
                'userId' => $request->input('userId', $this->id),
                'notes' => 'Transfer at ' . Carbon::now(),
            ],
            'callbackUrl' => url('/api/kopokopo-transfers'),
            'accessToken' => $accessToken,
        ]);

        if (($response['status'] ?? null) === 'success') {
            $this->recordInitiatedTransfer($request, $response['location']);

            return [true, 'Transfer initiated, awaiting confirmation from Kopokopo', $response];
        }

        Log::error('Kopokopo transfer failed', $response);

        return [false, $this->kopokopoErrorMessage($response, 'Kopokopo Transfer Failed'), $response];
    }

    /**
     * Kopokopo's K2 SDK normalizes every failure (a thrown SDK validation
     * exception, a rejected HTTP response, or a token-request failure) into
     * `['status' => 'error', 'data' => ...]`, but `data` itself is shaped
     * differently depending on which of those it was: a plain string for a
     * client-side validation exception, `['errorMessage' => ...]` for a
     * rejected send-money request, or `['errorDescription' => ...]` for a
     * rejected token request. This picks out whichever one is actually
     * present instead of a message that can't say what Kopokopo reported.
     */
    private function kopokopoErrorMessage(array $response, string $fallback): string
    {
        $data = $response['data'] ?? null;

        if (is_string($data)) {
            return $data;
        }

        if (is_array($data)) {
            return $data['errorMessage'] ?? $data['errorDescription'] ?? $fallback;
        }

        return $fallback;
    }

    /**
     * Pay one winning position's prize to its submitter via Kopokopo. A
     * successful initiation only means Kopokopo accepted the request, not
     * that the money has arrived, so this records kopokopo_reference
     * (an in-flight marker) rather than prize_paid_at; that only gets set
     * once their webhook confirms the transfer actually completed (see
     * KopokopoTransferRecordedListener). One row = one recipient = one transfer.
     *
     * @return array{0: bool, 1: string, 2: mixed}
     */
    public function payWinner(PhotoCompetitionWinner $winner): array
    {
        if ($winner->prize_paid_at) {
            return [false, 'This prize has already been paid', null];
        }

        if ($winner->kopokopo_reference) {
            return [false, 'A payout for this winner is already in progress', null];
        }

        if (! $winner->user) {
            return [false, 'This winner has no associated user', null];
        }

        return $this->payPrizes($winner->user, collect([$winner]));
    }

    /**
     * Pay every outstanding prize in $competition at once, with one transfer
     * per person: Kopokopo charges its fee per payment line, so someone who
     * won more than one place gets their prizes added up into a single
     * transfer. Anyone who can't be paid (flagged, for example) is skipped
     * and reported, without stopping the rest.
     *
     * @return array{paid: int, amount: int, failed: array<int, array{name: string, message: string}>}
     */
    public function payWinners(PhotoCompetition $competition): array
    {
        $competition->load('winners.user');

        $results = $competition->payableWinners()
            ->groupBy('user_id')
            ->map(fn(Collection $winners) => [
                'name' => $winners->first()->user->name,
                'amount' => (int) $winners->sum('prize_amount'),
                'result' => $this->payPrizes($winners->first()->user, $winners),
            ]);

        [$paid, $failed] = $results->partition(fn(array $payout) => $payout['result'][0]);

        return [
            'paid' => $paid->count(),
            'amount' => (int) $paid->sum('amount'),
            'failed' => $failed
                ->map(fn(array $payout) => ['name' => $payout['name'], 'message' => $payout['result'][1]])
                ->values()
                ->all(),
        ];
    }

    /**
     * Send $user one transfer covering all of $winners' prizes. Like a
     * single payout, this only records kopokopo_reference on each of them;
     * the webhook marks them paid (see KopokopoTransferRecordedListener).
     *
     * @param  Collection<int, PhotoCompetitionWinner>  $winners
     * @return array{0: bool, 1: string, 2: mixed}
     */
    private function payPrizes(User $user, Collection $winners): array
    {
        if ($user->isFlagged()) {
            return [false, $user->name . ' is flagged. Unflag them before paying.', null];
        }

        if (! $user->phone) {
            return [false, $user->name . ' has no M-Pesa phone number on file', null];
        }

        return $this->queueTransfer(
            [
                'destinationReference' => $user->phone,
                'amount' => $winners->sum('prize_amount'),
                'recipientName' => $user->name,
                'description' => self::prizeDescription($winners),
            ],
            fn(string $reference) => PhotoCompetitionWinner::query()
                ->whereKey($winners->pluck('id'))
                ->update(['kopokopo_reference' => $reference]),
        );
    }

    /**
     * "Black Gallery weekly challenge prize (#2)", or "(#2, #5)" for one
     * transfer covering several places.
     *
     * @param  Collection<int, PhotoCompetitionWinner>  $winners
     */
    public static function prizeDescription(Collection $winners): string
    {
        return $winners
            ->sortBy('position')
            ->map(fn(PhotoCompetitionWinner $winner) => '#' . $winner->position)
            ->pipe(fn(Collection $positions) => 'Black Gallery weekly challenge prize (' . $positions->implode(', ') . ')');
    }

    /**
     * Pay a monthly leaderboard challenge prize. Same in-flight convention
     * as payWinner(): this records kopokopo_reference, and the webhook sets
     * prize_paid_at (see KopokopoTransferRecordedListener).
     *
     * @return array{0: bool, 1: string, 2: mixed}
     */
    public function payLeaderboardWinner(LeaderboardChallengeWinner $winner): array
    {
        $user = $winner->user;

        return match (true) {
            $winner->prize_paid_at !== null => [false, 'This prize has already been paid', null],
            $winner->kopokopo_reference !== null => [false, 'A payout for this winner is already in progress', null],
            ! $user => [false, 'This winner has no associated user', null],
            $user->isFlagged() => [false, $user->name . ' is flagged. Unflag them before paying.', null],
            ! $user->phone => [false, $user->name . ' has no M-Pesa phone number on file', null],
            default => $this->sendLeaderboardPrize($winner, $user),
        };
    }

    /**
     * @return array{0: bool, 1: string, 2: mixed}
     */
    private function sendLeaderboardPrize(LeaderboardChallengeWinner $winner, User $user): array
    {
        return $this->queueTransfer(
            [
                'destinationReference' => $user->phone,
                'amount' => $winner->prize_amount,
                'recipientName' => $user->name,
                'description' => self::leaderboardPrizeDescription($winner),
            ],
            fn(string $reference) => $winner->update(['kopokopo_reference' => $reference]),
        );
    }

    /**
     * "Black Gallery November leaderboard prize (#2)"
     */
    public static function leaderboardPrizeDescription(LeaderboardChallengeWinner $winner): string
    {
        return "Black Gallery {$winner->month->format('F')} leaderboard prize (#{$winner->position})";
    }

    /**
     * Send the photographer their share of a photo sale via Kopokopo. Same
     * in-flight convention as payWinner(): this records payout_reference,
     * and payout_paid_at is only set once the webhook confirms the transfer
     * (see KopokopoTransferRecordedListener).
     *
     * @return array{0: bool, 1: string, 2: mixed}
     */
    public function payPhotographer(PhotoPurchase $purchase): array
    {
        if ($purchase->status !== PhotoPurchase::STATUS_PAID) {
            return [false, 'The buyer hasn\'t paid for this photo yet', null];
        }

        if ($purchase->payout_paid_at) {
            return [false, 'The photographer has already been paid for this sale', null];
        }

        if ($purchase->payout_reference) {
            return [false, 'A payout for this sale is already in progress', null];
        }

        if ($purchase->seller_amount < 1) {
            return [false, 'There is no photographer share to pay for this sale', null];
        }

        $seller = $purchase->seller;

        if (! $seller) {
            return [false, 'This sale has no photographer to pay', null];
        }

        if ($seller->isFlagged()) {
            return [false, $seller->name . ' is flagged. Unflag them before paying.', null];
        }

        if (! $seller->phone) {
            return [false, $seller->name . ' has no M-Pesa phone number on file', null];
        }

        return $this->queueTransfer(
            [
                'destinationReference' => $seller->phone,
                'amount' => $purchase->seller_amount,
                'recipientName' => $seller->name,
                'description' => 'Black Gallery photo sale',
            ],
            fn(string $reference) => $purchase->update(['payout_reference' => $reference]),
        );
    }

    /**
     * Pay a referrer for however many complete referral-reward batches
     * they've accumulated (see Referral::eligiblePayout()). As with
     * payWinner(), a successful initiation only means Kopokopo accepted the
     * request, so this records kopokopo_reference (and copies each
     * referral's own reward_rate into amount_paid) rather than marking the
     * referrals paid outright; paid_at only gets set once the webhook confirms the
     * transfer actually completed (see KopokopoTransferRecordedListener).
     *
     * Photo bonuses ride along in the same transfer, tracked through
     * photo_bonus_reference/photo_bonus_amount the same way (from each
     * referral's photo_bonus_rate).
     *
     * @param  array<int, string>  $referralIds  The specific unpaid referrals this payout covers.
     * @param  array<int, string>  $photoBonusReferralIds  Referrals whose photo bonus this payout covers.
     * @return array{0: bool, 1: string, 2: mixed}
     */
    public function payReferrer(
        User $referrer,
        float $totalAmount,
        array $referralIds,
        array $photoBonusReferralIds = [],
    ): array {
        if ($referralIds === [] && $photoBonusReferralIds === []) {
            return [false, $referrer->name . ' hasn\'t earned a referral reward yet', null];
        }

        if ($referrer->isFlagged()) {
            return [false, $referrer->name . ' is flagged. Unflag them before paying.', null];
        }

        if (! $referrer->phone) {
            return [false, $referrer->name . ' has no M-Pesa phone number on file', null];
        }

        return $this->queueTransfer(
            [
                'destinationReference' => $referrer->phone,
                'amount' => $totalAmount,
                'recipientName' => $referrer->name,
                'description' => 'Black Gallery referral reward',
            ],
            function (string $reference) use ($referralIds, $photoBonusReferralIds): void {
                Referral::query()
                    ->whereIn('id', $referralIds)
                    ->update([
                        'amount_paid' => DB::raw('reward_rate'),
                        'kopokopo_reference' => $reference,
                    ]);

                Referral::query()
                    ->whereIn('id', $photoBonusReferralIds)
                    ->update([
                        'photo_bonus_amount' => DB::raw('photo_bonus_rate'),
                        'photo_bonus_reference' => $reference,
                    ]);
            },
        );
    }

    /**
     * The trailing UUID segment of a Kopokopo Location URL, e.g.
     * ".../send_money/{this}", the same id that later shows up as the
     * webhook payload's top-level "data.id".
     */
    private function locationId(string $location): ?string
    {
        if ($location === '') {
            return null;
        }

        $segments = explode('/', rtrim($location, '/'));

        return end($segments) ?: null;
    }
}
