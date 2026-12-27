<?php

use App\Http\Controllers\Admin\AdminAiUsageController;
use App\Http\Controllers\Admin\AdminCommunicationController;
use App\Http\Controllers\Admin\AdminAnalyticsController;
use App\Http\Controllers\Admin\AdminDashboardController;
use App\Http\Controllers\Admin\AdminLeaderboardChallengeController;
use App\Http\Controllers\Admin\AdminNoticeController;
use App\Http\Controllers\Admin\AdminPhotoCompetitionController;
use App\Http\Controllers\Admin\AdminPhotoLikeController;
use App\Http\Controllers\Admin\AdminPhotoPurchaseController;
use App\Http\Controllers\Admin\AdminReferralController;
use App\Http\Controllers\Admin\AdminSupportTicketController;
use App\Http\Controllers\Admin\AdminUserController;
use App\Http\Controllers\Admin\AdminUserLoginController;
use App\Http\Controllers\Auth\AdminPasswordLoginController;
use App\Http\Controllers\FilePondController;
use App\Http\Controllers\KopokopoRecipientController;
use App\Http\Controllers\KopokopoTransferController;
use App\Http\Controllers\MailgunWebhookController;
use App\Http\Controllers\MPESATransactionController;
use App\Http\Controllers\NoticeController;
use App\Http\Controllers\NotificationController;
use App\Http\Controllers\PhoneVerificationController;
use App\Http\Controllers\OnboardingController;
use App\Http\Controllers\PhotoBookmarkController;
use App\Http\Controllers\PhotoCompetitionController;
use App\Http\Controllers\PhotoController;
use App\Http\Controllers\ExtraPhotoPurchaseController;
use App\Http\Controllers\PhotoLikeController;
use App\Http\Controllers\PhotoPurchaseController;
use App\Http\Controllers\PhotoSlotPurchaseController;
use App\Http\Controllers\PushActionController;
use App\Http\Controllers\PushSubscriptionController;
use App\Http\Controllers\ReferralController;
use App\Http\Controllers\SupportTicketController;
use App\Http\Controllers\TermsAcceptanceController;
use App\Http\Controllers\UserController;
use App\Http\Controllers\UserEventController;
use App\Http\Controllers\UserProfileController;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Route;

/*
|--------------------------------------------------------------------------
| API Routes
|--------------------------------------------------------------------------
|
| Here is where you can register API routes for your application. These
| routes are loaded by the RouteServiceProvider within a group which
| is assigned the "api" middleware group. Enjoy building your API!
|
 */

Route::middleware('auth:sanctum')->get('/user', function (Request $request) {
    return $request->user();
});

// Public: the welcome page reads it before anyone signs in. Registered
// ahead of the auth group so its photos/{id} route doesn't swallow it.
Route::get('photos/features', [PhotoCompetitionController::class, 'features'])
    ->name('photos.features');

// Public so guests can browse the compete and discover pages. A signed-in
// viewer still resolves through auth.optional, so their own likes and
// purchases come back. Ahead of the auth group for the same reason as
// photos/features.
Route::middleware('auth.optional')->group(function () {
    Route::get('photos/current', [PhotoCompetitionController::class, 'current']);
    Route::get('photos/discover', [PhotoCompetitionController::class, 'discover']);
    Route::get('photos/weekly-winners', [PhotoCompetitionController::class, 'weeklyWinners']);

    // Page views and shares from the browser, guests included.
    Route::post('events', [UserEventController::class, 'store'])
        ->middleware('throttle:120,1')
        ->name('events.store');
});

Route::middleware('auth:sanctum')->group(function () {

    Route::get('auth', [UserController::class, 'auth']);

    Route::get('leaderboard', [PhotoCompetitionController::class, 'leaderboard']);

    Route::get('users/{user}/profile', [UserProfileController::class, 'show'])->name('users.profile');
    Route::get('users/{user}/photos', [UserProfileController::class, 'photos'])->name('users.photos');

    Route::get('bookmarks', [PhotoBookmarkController::class, 'index'])->name('bookmarks.index');
    Route::post('photos/{photo}/bookmark', [PhotoBookmarkController::class, 'store'])->name('photos.bookmark.store');
    Route::delete('photos/{photo}/bookmark', [PhotoBookmarkController::class, 'destroy'])->name('photos.bookmark.destroy');

    Route::apiResources([
        "notifications" => NotificationController::class,
    ]);

    // Throttled because every customer message costs an AI reply.
    Route::get('support-tickets/mine', [SupportTicketController::class, 'mine'])->name('support-tickets.mine');
    Route::post('support-tickets', [SupportTicketController::class, 'store'])->middleware('throttle:6,1')->name('support-tickets.store');
    Route::get('support-tickets/pending', [SupportTicketController::class, 'pending'])->name('support-tickets.pending');
    Route::get('support-tickets/{id}', [SupportTicketController::class, 'show'])->name('support-tickets.show');
    Route::post('support-tickets/{id}/messages', [SupportTicketController::class, 'storeMessage'])->middleware('throttle:10,1')->name('support-tickets.messages.store');
    Route::post('support-tickets/{id}/close', [SupportTicketController::class, 'close'])->name('support-tickets.close');

    Route::post('terms/accept', [TermsAcceptanceController::class, 'store'])->name('terms.accept');

    Route::post('push-subscriptions', [PushSubscriptionController::class, 'store']);
    Route::delete('push-subscriptions', [PushSubscriptionController::class, 'destroy']);

    Route::post('onboarding/install', [OnboardingController::class, 'completeInstall']);
    Route::post('onboarding/permissions', [OnboardingController::class, 'completePermissions']);
    Route::post('onboarding/pwa-installed', [OnboardingController::class, 'recordPwaInstalled']);

    Route::get('photos/{id}', [PhotoController::class, 'show']);
    Route::post('photos', [PhotoController::class, 'store']);
    Route::patch('photos/{photo}', [PhotoController::class, 'update']);
    Route::delete('photos/{id}', [PhotoController::class, 'destroy']);
    Route::post('photos/{id}/like', [PhotoLikeController::class, 'store']);
    Route::post('photos/{photo}/images', [PhotoController::class, 'storeImages']);

    Route::post('photo-slot-purchases', [PhotoSlotPurchaseController::class, 'store']);
    Route::get('photo-slot-purchases/{purchase}', [PhotoSlotPurchaseController::class, 'show']);
    Route::post('extra-photo-purchases', [ExtraPhotoPurchaseController::class, 'store']);
    Route::post('photos/{photo}/purchases', [PhotoPurchaseController::class, 'store']);
    Route::get('photos/{photo}/downloads', [PhotoPurchaseController::class, 'downloads']);
    Route::get('photo-purchases/{purchase}', [PhotoPurchaseController::class, 'show']);

    Route::post('phone-verifications', [PhoneVerificationController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('phone-verifications.store');
    Route::get('phone-verifications/{verification}', [PhoneVerificationController::class, 'show'])
        ->name('phone-verifications.show');

    Route::get('referrals/settings', [ReferralController::class, 'settings'])->name('referrals.settings');
    Route::get('referrals/mine', [ReferralController::class, 'mine'])->name('referrals.mine');

    Route::get('notices/next', [NoticeController::class, 'next'])->name('notices.next');
    Route::post('notices/{notice}/events', [NoticeController::class, 'storeEvent'])->name('notices.events.store');
});

Route::middleware(['auth:sanctum', 'admin'])
    ->prefix('admin')
    ->name('admin.')
    ->group(function () {
        Route::get('dashboard', [AdminDashboardController::class, 'index'])->name('dashboard');
        Route::post('password-login-link', [AdminPasswordLoginController::class, 'link'])->name('password-login-link');
        Route::get('users', [UserController::class, 'index'])->name('users.index');
        Route::get('users/settings', [AdminUserController::class, 'settings'])->name('users.settings');
        Route::put('users/settings', [AdminUserController::class, 'updateSettings'])->name('users.settings.update');
        Route::get('user-logins', [AdminUserLoginController::class, 'index'])->name('user-logins.index');
        Route::get('communications', [AdminCommunicationController::class, 'index'])->name('communications.index');
        Route::patch('users/{id}/verify', [UserController::class, 'update'])->name('users.verify');
        Route::get('photo-competitions', [AdminPhotoCompetitionController::class, 'index'])->name('photo-competitions.index');
        Route::get('photo-competitions/recent', [AdminPhotoCompetitionController::class, 'recent'])->name('photo-competitions.recent');
        Route::get('photo-slot-purchases', [AdminPhotoCompetitionController::class, 'slotPurchases'])->name('photo-slot-purchases.index');
        Route::put('photo-competitions/prize-tiers', [AdminPhotoCompetitionController::class, 'updatePrizeTiers'])->name('photo-competitions.prize-tiers');
        Route::put('photo-competitions/extra-slot', [AdminPhotoCompetitionController::class, 'updateExtraSlot'])->name('photo-competitions.extra-slot');
        Route::put('photo-competitions/extra-photo', [AdminPhotoCompetitionController::class, 'updateExtraPhoto'])->name('photo-competitions.extra-photo');
        Route::put('photo-competitions/seed-posters', [AdminPhotoCompetitionController::class, 'updateSeedPosters'])->name('photo-competitions.seed-posters');
        Route::put('photo-competitions/seed-likes', [AdminPhotoCompetitionController::class, 'updateSeedLikes'])->name('photo-competitions.seed-likes');
        Route::put('photo-competitions/schedule', [AdminPhotoCompetitionController::class, 'updateSchedule'])->name('photo-competitions.schedule');
        Route::put('photo-competitions/active', [AdminPhotoCompetitionController::class, 'updateActive'])->name('photo-competitions.update-active');
        Route::post('photo-competition-winners/{winner}/pay', [AdminPhotoCompetitionController::class, 'payWinner'])->name('photo-competition-winners.pay');
        Route::post('photo-competitions/{competition}/pay-winners', [AdminPhotoCompetitionController::class, 'payWinners'])->name('photo-competitions.pay-winners');
        Route::get('leaderboard-challenge', [AdminLeaderboardChallengeController::class, 'index'])->name('leaderboard-challenge.index');
        Route::put('leaderboard-challenge/prize-tiers', [AdminLeaderboardChallengeController::class, 'updatePrizeTiers'])->name('leaderboard-challenge.prize-tiers');
        Route::post('leaderboard-challenge-winners/{winner}/pay', [AdminLeaderboardChallengeController::class, 'pay'])->name('leaderboard-challenge-winners.pay');
        Route::post('photo-competitions/{competition}/load-wallet', [AdminPhotoCompetitionController::class, 'loadWallet'])->name('photo-competitions.load-wallet');
        Route::get('photo-purchases', [AdminPhotoPurchaseController::class, 'index'])->name('photo-purchases.index');
        Route::put('photo-purchases/settings', [AdminPhotoPurchaseController::class, 'updateSettings'])->name('photo-purchases.settings');
        Route::post('photo-purchases/{purchase}/pay', [AdminPhotoPurchaseController::class, 'pay'])->name('photo-purchases.pay');
        Route::get('kopokopo-transfers', [KopokopoTransferController::class, 'index'])->name('kopokopo-transfers.index');
        Route::post('kopokopo-transfers/initiate', [KopokopoTransferController::class, 'initiateTransfer'])->name('kopokopo-transfers.initiate');
        Route::get('kopokopo-recipients', [KopokopoRecipientController::class, 'index'])->name('kopokopo-recipients.index');
        Route::post('kopokopo-recipients', [KopokopoRecipientController::class, 'store'])->name('kopokopo-recipients.store');
        Route::get('referrals', [AdminReferralController::class, 'index'])->name('referrals.index');
        Route::get('referrals/recent', [AdminReferralController::class, 'recent'])->name('referrals.recent');
        Route::put('referrals/settings', [AdminReferralController::class, 'updateSettings'])->name('referrals.settings');
        Route::post('referrals/load-wallet', [AdminReferralController::class, 'loadWallet'])->name('referrals.load-wallet');
        Route::post('referrals/{user}/pay', [AdminReferralController::class, 'pay'])->name('referrals.pay');
        Route::post('users/{user}/referrer', [AdminReferralController::class, 'attach'])->name('users.referrer');
        Route::post('users/{user}/request-phone', [AdminUserController::class, 'requestPhone'])->name('users.request-phone');
        Route::put('users/{user}/flag', [AdminUserController::class, 'flag'])->name('users.flag');
        Route::get('users/{user}/related', [AdminUserController::class, 'related'])->name('users.related');
        Route::delete('users/{user}', [AdminUserController::class, 'destroy'])->name('users.destroy');

        // Each question costs an AI call that can run several tools.
        Route::post('analytics/ask', [AdminAnalyticsController::class, 'ask'])
            ->middleware('throttle:20,1')
            ->name('analytics.ask');
        Route::get('analytics/answers/{id}', [AdminAnalyticsController::class, 'answer'])->name('analytics.answer');
        Route::get('photos/{photo}/likes', [AdminPhotoLikeController::class, 'index'])->name('photos.likes.index');
        Route::delete('photos/{photo}/likes/flagged', [AdminPhotoLikeController::class, 'destroyFlagged'])->name('photos.likes.destroy-flagged');
        Route::post('photos/{photo}/likes/{user}', [AdminPhotoLikeController::class, 'toggle'])->name('photos.likes.toggle');
        Route::get('notices', [AdminNoticeController::class, 'index'])->name('notices.index');
        Route::post('notices', [AdminNoticeController::class, 'store'])->name('notices.store');
        Route::put('notices/limits', [AdminNoticeController::class, 'updateLimits'])->name('notices.limits');
        Route::get('notices/events', [AdminNoticeController::class, 'events'])->name('notices.events');
        Route::put('notices/{notice}', [AdminNoticeController::class, 'update'])->name('notices.update');
        Route::delete('notices/{notice}', [AdminNoticeController::class, 'destroy'])->name('notices.destroy');
        Route::get('support-tickets', [AdminSupportTicketController::class, 'index'])->name('support-tickets.index');
        Route::get('support-tickets/{supportTicket}', [AdminSupportTicketController::class, 'show'])->name('support-tickets.show');
        Route::post('support-tickets/{supportTicket}/messages', [AdminSupportTicketController::class, 'storeMessage'])->name('support-tickets.messages.store');
        Route::post('support-tickets/{supportTicket}/drafts', [AdminSupportTicketController::class, 'draft'])->name('support-tickets.drafts.store');
        Route::get('support-tickets/drafts/{id}', [AdminSupportTicketController::class, 'showDraft'])->name('support-tickets.drafts.show');
        Route::put('support-tickets/{supportTicket}/status', [AdminSupportTicketController::class, 'updateStatus'])->name('support-tickets.status');
    });

// Gated like Telescope rather than by the single-admin `admin` middleware.
Route::middleware(['auth:sanctum', 'can:viewAiUsage'])
    ->prefix('admin/ai-usage')
    ->name('admin.ai-usage.')
    ->group(function () {
        Route::get('/', [AdminAiUsageController::class, 'index'])->name('index');
        Route::put('settings', [AdminAiUsageController::class, 'updateSettings'])->name('settings');
    });

// Signed, short-lived links handed out by PhotoPurchaseController::downloads(),
// so a plain browser download works without the API's bearer token.
Route::get('photos/{photo}/download/{image?}', [PhotoPurchaseController::class, 'download'])
    ->middleware('signed')
    ->name('photos.download');

// Background buttons on web push notifications. The signature stands in
// for the user's token, since the service worker doesn't have it.
Route::prefix('push-actions/{user}')
    ->middleware(['signed:relative', 'throttle:30,1'])
    ->name('push-actions.')
    ->controller(PushActionController::class)
    ->group(function () {
        Route::post('photos/{photo}/like', 'likePhoto')->name('photos.like');
        Route::post('support-tickets/{supportTicket}/read', 'readSupportTicket')->name('support-tickets.read');
        Route::post('support-tickets/{supportTicket}/resolve', 'resolveSupportTicket')->name('support-tickets.resolve');
        Route::post('users/{subject}/verify', 'verifyUser')->name('users.verify');
    });

// Kopokopo's send_money callback — hit by Kopokopo itself, not the admin UI.
Route::post('kopokopo-transfers', [KopokopoTransferController::class, 'store']);

// Kopokopo's STK push (incoming payment) callback, hit by Kopokopo itself.
Route::post('mpesa-transactions', [MPESATransactionController::class, 'store']);

// Mailgun's delivery webhooks, checked against its signing key.
Route::post('webhooks/mailgun', [MailgunWebhookController::class, 'store'])->name('webhooks.mailgun');

/*
 * Filepond Controller
 */
Route::prefix('filepond')
    ->middleware('auth:sanctum')
    ->group(function () {
        Route::controller(FilePondController::class)->group(function () {
            // Support Tickets
            Route::post('support-tickets/attachments', 'storeSupportTicketAttachment')->middleware('throttle:10,1');
            Route::delete('support-tickets/attachments/{id}', 'destroySupportTicketAttachment');

            Route::post('photos', 'storePhoto');
            Route::delete('photos/{id}', 'destroyPhoto');
        });
    });
