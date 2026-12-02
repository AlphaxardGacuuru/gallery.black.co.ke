<?php

namespace App\Http\Controllers\Settings;

use App\Http\Controllers\Controller;
use App\Http\Requests\Settings\UpdateNotificationPreferencesRequest;
use App\Http\Services\UserService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class NotificationPreferencesController extends Controller
{
    public function __construct(protected UserService $userService)
    {
        //
    }

    /**
     * Update which emails the user wants to receive — merged into the same
     * users.settings blob that also holds onboarding progress, so this only
     * touches the two notification keys and leaves the rest untouched.
     */
    public function update(UpdateNotificationPreferencesRequest $request): JsonResponse
    {
        $this->userService->updateNotificationPreferences($request->user(), $request->validated());

        return response()->json([
            'saved' => true,
            'message' => __('Notification preferences updated.'),
        ]);
    }

    /**
     * Start emailing an address Mailgun reported as bad again, once the
     * user says they've fixed it (e.g. freed up space). If it still
     * bounces, it's marked again.
     */
    public function resumeEmail(Request $request): JsonResponse
    {
        $this->userService->resumeEmail($request->user());

        return response()->json([
            'saved' => true,
            'message' => __('Emails will start again.'),
        ]);
    }
}
