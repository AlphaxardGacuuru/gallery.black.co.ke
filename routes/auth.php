<?php

use App\Http\Controllers\Auth\AdminPasswordLoginController;
use App\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Http\Controllers\Auth\ConfirmablePasswordController;
use App\Http\Controllers\Auth\EmailVerificationNotificationController;
use App\Http\Controllers\Auth\EmailVerificationPromptController;
use App\Http\Controllers\Auth\NewPasswordController;
use App\Http\Controllers\Auth\PasswordResetLinkController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\Auth\TwoFactorController;
use App\Http\Controllers\Auth\VerifyEmailController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

// Referral links were shared as /register?ref=<userId> before sign-up moved
// to Google-only on /login, so keep those links working by forwarding them
// on with their query string (and the ref) intact.
Route::get('register', fn(Request $request) => redirect()->to(
    '/login' . ($request->getQueryString() ? '?' . $request->getQueryString() : '')
));

Route::middleware('guest')->group(function() {
    Route::get('login', fn() => view('app'))->name('login');

    Route::get('forgot-password', fn() => view('app'))
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', fn() => view('app'))
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->name('password.update');
});

// Password sign-in for the password login admin only, through a signed
// link from the admin portal (see AdminPasswordLoginController).
Route::get('admin-login', fn() => view('app'))
    ->middleware('signed:relative')
    ->name('admin-password-login');

Route::post('admin-login', [AdminPasswordLoginController::class, 'store'])
    ->middleware(['signed:relative', 'throttle:5,1'])
    ->name('admin-password-login.store');

Route::get('two-factor-challenge', fn() => view('app'))
    ->name('two-factor.login');

Route::post('two-factor-challenge', [TwoFactorChallengeController::class, 'store']);

Route::get('verify-email/{id}/{hash}', [EmailVerificationPromptController::class, '__invoke'])
    ->middleware('throttle:6,1')
    ->name('verification.notice');

Route::middleware('auth:sanctum')->group(function() {
    Route::post('verify-email/{id}/{hash}', [VerifyEmailController::class, '__invoke'])
        // ->middleware(['signed', 'throttle:6,1'])
        ->middleware(['throttle:6,1'])
        ->name('verification.verify');

    Route::post('email/verification-notification', [EmailVerificationNotificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('verification.send');

    Route::get('confirm-password', fn() => view('app'))
        ->name('password.confirm');

    Route::post('confirm-password', [ConfirmablePasswordController::class, 'store']);

    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');

    Route::post('two-factor/enable', [TwoFactorController::class, 'enable'])
        ->name('two-factor.enable');

    Route::post('two-factor/confirm', [TwoFactorController::class, 'confirm'])
        ->name('two-factor.confirm');

    Route::post('two-factor/disable', [TwoFactorController::class, 'disable'])
        ->name('two-factor.disable');

    Route::get('two-factor/qr-code', [TwoFactorController::class, 'qrCode'])
        ->name('two-factor.qr-code');

    Route::get('two-factor/secret-key', [TwoFactorController::class, 'secretKey'])
        ->name('two-factor.secret-key');

    Route::get('two-factor/recovery-codes', [TwoFactorController::class, 'recoveryCodes'])
        ->name('two-factor.recovery-codes');

    Route::post('two-factor/recovery-codes', [TwoFactorController::class, 'regenerateRecoveryCodes'])
        ->name('two-factor.recovery-codes.regenerate');
});

/*
 * Social logins */
Route::get('login/{website}/redirect', [AuthenticatedSessionController::class, 'redirectToProvider'])
    ->middleware('guest')
    ->name('login.provider.redirect');

Route::get('login/{website}/callback', [AuthenticatedSessionController::class, 'handleProviderCallback'])
    ->name('login.provider.callback');
