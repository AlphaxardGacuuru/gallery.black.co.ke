<?php

namespace App\Http\Controllers\Admin;

use App\Enums\VerificationReason;
use App\Events\PhoneNumberRequestedEvent;
use App\Http\Controllers\Controller;
use App\Http\Resources\UserResource;
use App\Http\Services\RelatedAccountService;
use App\Http\Services\UserService;
use App\Models\Setting;
use App\Models\User;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class AdminUserController extends Controller
{
    public function __construct(protected UserService $userService)
    {
        //
    }

    /**
     * Flag or unflag $user. Flagging notifies them on every channel, with
     * how to dispute it. The reason is an admin-only note.
     */
    public function flag(Request $request, User $user): JsonResponse
    {
        $data = $request->validate([
            'flagged' => ['required', 'boolean'],
            'reason' => ['nullable', 'string', 'max:255'],
        ]);

        // An admin's flag replaces an automatic one, which the user could
        // otherwise lift by themselves.
        if ($data['flagged'] && (! $user->isFlagged() || $user->isFlaggedUntilPhone() || $user->isFlaggedUntilPhoneVerified())) {
            $this->userService->flag($user, $data['reason'] ?? null);
        }

        if (! $data['flagged'] && $user->isFlagged()) {
            $this->userService->unflag($user);
        }

        return response()->json([
            'data' => new UserResource($user->fresh()),
        ]);
    }

    /**
     * Accounts that may belong to the same person as $user, through a
     * shared M-Pesa number or IP address. See RelatedAccountService.
     */
    public function related(User $user, RelatedAccountService $relatedAccountService): JsonResponse
    {
        return response()->json([
            'data' => $relatedAccountService->forUser($user)
                ->map(fn (array $match) => [
                    'id' => $match['user']->id,
                    'name' => $match['user']->name,
                    'email' => $match['user']->email,
                    'avatar' => $match['user']->avatar,
                    'flagged' => $match['user']->isFlagged(),
                    'createdAt' => $match['user']->created_at,
                    'mpesaNumbers' => $match['mpesaNumbers'],
                    'ips' => $match['ips']
                        ->map(fn (object $ip) => [
                            'ipAddress' => $ip->ip_address,
                            'days' => (int) $ip->days,
                            'sameDays' => (int) $ip->same_days,
                            'lastSeenOn' => $ip->last_seen_on,
                        ])
                        ->all(),
                ]),
        ]);
    }

    /**
     * Permanently delete $user and everything they posted.
     */
    public function destroy(User $user): JsonResponse
    {
        $this->userService->deleteAccount($user);

        return response()->json([
            'message' => "{$user->name} deleted",
        ]);
    }

    /**
     * Email $user asking them to add the M-Pesa phone number that prizes
     * and payouts are sent to.
     */
    public function requestPhone(User $user): JsonResponse
    {
        if ($user->phone) {
            throw ValidationException::withMessages([
                'phone' => "{$user->name} already has a phone number.",
            ]);
        }

        PhoneNumberRequestedEvent::dispatch($user);

        return response()->json([
            'message' => "Asked {$user->name} to add their phone number.",
        ]);
    }

    public function settings(): JsonResponse
    {
        return response()->json([
            'data' => [
                'screenNewSignups' => User::screensNewSignups(),
                'phoneVerificationFee' => User::phoneVerificationFee(),
                'verificationReasons' => collect(VerificationReason::adminChoices())
                    ->map(fn (VerificationReason $reason) => [
                        'value' => $reason->value,
                        'label' => $reason->label(),
                    ]),
            ],
        ]);
    }

    /**
     * Switch sign-up screening on or off (accounts it already flagged stay
     * flagged until they add a phone number), or set the fee for
     * confirming a new phone number (0 stops changes being flagged; anyone
     * already flagged still pays the fee in force when they pay).
     */
    public function updateSettings(Request $request): JsonResponse
    {
        $data = $request->validate([
            'screenNewSignups' => ['sometimes', 'boolean'],
            'phoneVerificationFee' => ['sometimes', 'integer', 'min:0', 'max:1000'],
        ]);

        collect([
            User::SETTING_SCREEN_NEW_SIGNUPS => 'screenNewSignups',
            User::SETTING_PHONE_VERIFICATION_FEE => 'phoneVerificationFee',
        ])
            ->filter(fn (string $field) => array_key_exists($field, $data))
            ->each(fn (string $field, string $key) => Setting::query()
                ->updateOrCreate(['key' => $key], ['value' => $data[$field]]));

        return response()->json(['data' => $data]);
    }
}
