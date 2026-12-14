<?php

namespace App\Http\Controllers;

use App\Http\Resources\UserResource;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class TermsAcceptanceController extends Controller
{
    /**
     * Record that the signed in user accepted the current terms.
     */
    public function store(Request $request): JsonResponse
    {
        $request->validate([
            'terms' => 'accepted',
        ], [
            'terms.accepted' => 'Please accept the Terms of Service and Privacy Policy to continue.',
        ]);

        $user = $request->user();

        $user->forceFill(['terms_accepted_at' => now()])
            ->save();

        return response()->json([
            'status' => true,
            'message' => 'Thanks for accepting the terms',
            'data' => UserResource::make($user),
        ]);
    }
}
