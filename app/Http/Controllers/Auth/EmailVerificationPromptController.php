<?php

namespace App\Http\Controllers\Auth;

use App\Http\Controllers\Controller;
use App\Models\User;
use Illuminate\Auth\Events\Verified;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

class EmailVerificationPromptController extends Controller
{
    /**
     * The link in the verification email. The signed URL and the email hash
     * prove the address is theirs, so it verifies straight away without
     * signing in: the link is often opened in a phone's mail app or browser,
     * away from the installed app's session. Ends on /email/verify, which
     * shows the result and stays open in a mobile browser.
     */
    public function __invoke(Request $request, string $id, string $hash): RedirectResponse
    {
        $user = User::query()
            ->find($id);

        $isValid = $request->hasValidSignature()
            && $user
            && hash_equals(sha1($user->getEmailForVerification()), $hash);

        if (! $isValid) {
            return redirect('/email/verify?status=invalid');
        }

        if (! $user->hasVerifiedEmail() && $user->markEmailAsVerified()) {
            event(new Verified($user));
        }

        return redirect('/email/verify?status=verified');
    }
}
