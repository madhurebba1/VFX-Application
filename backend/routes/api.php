<?php

use App\Http\Controllers\Api\V1\AssignmentController;
use App\Http\Controllers\Api\V1\CheckoutController;
use App\Http\Controllers\Api\V1\FinancePaymentController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\PaymentWebhookController;
use App\Http\Controllers\Api\V1\SellerAccountController;
use App\Http\Controllers\Api\V1\AuthController;
use App\Http\Controllers\Api\V1\CategoryController;
use App\Http\Controllers\Api\V1\ContactController;
use App\Http\Controllers\Api\V1\ConversationController;
use App\Http\Controllers\Api\V1\DashboardController;
use App\Http\Controllers\Api\V1\DeliverableController;
use App\Http\Controllers\Api\V1\LegacyCatalogController;
use App\Http\Controllers\Api\V1\AdminMediaController;
use App\Http\Controllers\Api\V1\LiveKitController;
use App\Http\Controllers\Api\V1\MediaController;
use App\Http\Controllers\Api\V1\NotificationController;
use App\Http\Controllers\Api\V1\OrganizationController;
use App\Http\Controllers\Api\V1\PortfolioController;
use App\Http\Controllers\Api\V1\ProjectController;
use App\Http\Controllers\Api\V1\ProposalController;
use App\Http\Controllers\Api\V1\ProviderController;
use App\Http\Controllers\Api\V1\ReviewController;
use App\Http\Controllers\Api\V1\ServiceController;
use App\Http\Controllers\Api\V1\ShowreelController;
use App\Http\Controllers\Api\V1\StudioController;
use App\Http\Controllers\Api\V1\UserController;
use Illuminate\Support\Facades\Route;

Route::prefix('v1')->group(function () {
    Route::prefix('auth')->group(function () {
        Route::middleware('throttle:auth')->group(function () {
            Route::post('register', [AuthController::class, 'register']);
            Route::post('login', [AuthController::class, 'login']);
            Route::post('forgot-password', [AuthController::class, 'forgotPassword']);
            Route::post('reset-password', [AuthController::class, 'resetPassword']);
        });

        Route::middleware('auth:sanctum')->group(function () {
            Route::post('logout', [AuthController::class, 'logout']);
            Route::get('user', [AuthController::class, 'user']);
            Route::post('email/verification-notification', [AuthController::class, 'sendVerification']);
        });
    });

    Route::get('auth/email/verify/{id}/{hash}', [AuthController::class, 'verify'])
        ->name('verification.verify');

    Route::middleware(['auth:sanctum', 'active'])->group(function () {
        Route::get('users/me', [UserController::class, 'me']);
        Route::put('users/me', [UserController::class, 'updateMe']);
        Route::put('users/me/password', [UserController::class, 'updatePassword']);
        Route::get('dashboard', [DashboardController::class, 'show']);
    });

    Route::get('categories', [CategoryController::class, 'index']);
    Route::get('services', [ServiceController::class, 'index']);
    Route::get('services/{service}', [ServiceController::class, 'show']);
    Route::get('providers', [ProviderController::class, 'index']);
    Route::get('providers/{provider}', [ProviderController::class, 'show']);
    Route::get('providers/{provider}/reviews', [ReviewController::class, 'forUser']);
    Route::get('organizations', [OrganizationController::class, 'index']);
    Route::get('organizations/{organization}', [OrganizationController::class, 'show']);
    Route::get('organizations/{organization}/reviews', [ReviewController::class, 'forOrganization']);
    Route::get('studios', [StudioController::class, 'index']);
    Route::get('studios/{organization}', [StudioController::class, 'show']);
    Route::get('projects', [ProjectController::class, 'index']);
    Route::get('projects/{project}', [ProjectController::class, 'show']);
    Route::get('portfolios/{portfolio}', [PortfolioController::class, 'show']);
    Route::get('providers/{provider}/media', [MediaController::class, 'forProvider']);
    Route::get('studios/{organization}/media', [MediaController::class, 'forStudio']);
    Route::get('media/{media}/access', [MediaController::class, 'access'])->name('media.access');
    Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:auth');
    Route::post('webhooks/payments/{provider}', [PaymentWebhookController::class, 'store']);

    Route::middleware(['auth:sanctum', 'active', 'verified'])->group(function () {
        Route::get('users/{user}', [UserController::class, 'show']);

        Route::put('provider-profile', [ProviderController::class, 'update'])->middleware('capability:provide');
        Route::get('provider-services', [ServiceController::class, 'myListings'])->middleware('capability:provide');
        Route::post('provider-services', [ServiceController::class, 'storeListing'])->middleware('capability:provide');
        Route::put('provider-services/{provider_service}', [ServiceController::class, 'updateListing'])->middleware('capability:provide');
        Route::patch('provider-services/{provider_service}', [ServiceController::class, 'updateListing'])->middleware('capability:provide');
        Route::delete('provider-services/{provider_service}', [ServiceController::class, 'destroyListing'])->middleware('capability:provide');

        Route::post('organizations', [OrganizationController::class, 'store']);
        Route::put('organizations/{organization}', [OrganizationController::class, 'update']);
        Route::get('organizations/{organization}/members', [OrganizationController::class, 'members']);
        Route::patch('organizations/{organization}/members/{member}', [OrganizationController::class, 'updateMember']);
        Route::delete('organizations/{organization}/members/{member}', [OrganizationController::class, 'removeMember']);
        Route::get('organizations/{organization}/invitations', [OrganizationController::class, 'invitations']);
        Route::post('organizations/{organization}/invitations', [OrganizationController::class, 'invite']);
        Route::delete('organizations/{organization}/invitations/{invitation}', [OrganizationController::class, 'revokeInvitation']);
        Route::get('invitations', [OrganizationController::class, 'myInvitations']);
        Route::post('invitations/{token}/accept', [OrganizationController::class, 'acceptInvitation']);
        Route::post('invitations/{token}/decline', [OrganizationController::class, 'declineInvitation']);
        Route::put('studios/{organization}', [StudioController::class, 'update']);

        Route::post('projects', [ProjectController::class, 'store'])->middleware('capability:hire');
        Route::put('projects/{project}', [ProjectController::class, 'update']);
        Route::patch('projects/{project}', [ProjectController::class, 'update']);
        Route::delete('projects/{project}', [ProjectController::class, 'destroy']);
        Route::post('projects/{project}/publish', [ProjectController::class, 'publish']);
        Route::post('projects/{project}/close', [ProjectController::class, 'close']);
        Route::post('projects/{project}/reopen', [ProjectController::class, 'reopen']);
        Route::post('projects/{project}/attachments', [ProjectController::class, 'storeAttachment']);
        Route::get('projects/{project}/attachments/{attachment}/download', [ProjectController::class, 'downloadAttachment']);
        Route::get('projects/{project}/proposals', [ProposalController::class, 'indexForProject']);
        Route::post('projects/{project}/proposals', [ProposalController::class, 'store'])->middleware('capability:provide');

        Route::get('proposals', [ProposalController::class, 'index']);
        Route::get('proposals/{proposal}', [ProposalController::class, 'show']);
        Route::patch('proposals/{proposal}/status', [ProposalController::class, 'updateStatus']);

        Route::get('assignments', [AssignmentController::class, 'index']);
        Route::get('assignments/{assignment}', [AssignmentController::class, 'show']);
        Route::patch('assignments/{assignment}', [AssignmentController::class, 'update']);
        Route::post('assignments/{assignment}/deliverables', [DeliverableController::class, 'store']);
        Route::get('assignments/{assignment}/deliverables', [DeliverableController::class, 'index']);
        Route::post('assignments/{assignment}/checkout', [CheckoutController::class, 'store']);
        Route::post('payment-intents/{paymentIntent}/confirm', [CheckoutController::class, 'confirm']);
        Route::get('payments', [PaymentController::class, 'index']);
        Route::get('payments/{payment}', [PaymentController::class, 'show']);
        Route::patch('payments/{payment}/capture', [PaymentController::class, 'markCaptured']);
        Route::post('payments/{payment}/refunds', [PaymentController::class, 'refund']);
        Route::post('payments/{payment}/disputes', [PaymentController::class, 'dispute']);
        Route::post('disputes/{dispute}/resolve', [PaymentController::class, 'resolveDispute']);
        Route::post('seller-accounts', [SellerAccountController::class, 'store']);
        Route::post('seller-accounts/{sellerAccount}/simulate', [SellerAccountController::class, 'simulate']);
        Route::post('finance/commission-rules', [FinancePaymentController::class, 'storeCommissionRule']);
        Route::post('finance/transfers/{sellerTransfer}/retry', [FinancePaymentController::class, 'retryTransfer']);
        Route::post('finance/transfers/{sellerTransfer}/release', [FinancePaymentController::class, 'releaseTransfer']);
        Route::post('finance/payouts', [FinancePaymentController::class, 'settle']);
        Route::patch('deliverables/{deliverable}', [DeliverableController::class, 'review']);
        Route::get('deliverables/{deliverable}/download', [DeliverableController::class, 'download']);

        Route::post('reviews', [ReviewController::class, 'store']);
        Route::get('portfolios', [PortfolioController::class, 'index']);
        Route::put('portfolios', [PortfolioController::class, 'upsert']);
        Route::put('portfolios/{portfolio}', [PortfolioController::class, 'update']);
        Route::patch('portfolios/{portfolio}', [PortfolioController::class, 'update']);
        Route::delete('portfolios/{portfolio}', [PortfolioController::class, 'destroy']);

        Route::get('conversations', [ConversationController::class, 'index']);
        Route::post('conversations', [ConversationController::class, 'store']);
        Route::get('conversations/{conversation}/messages', [ConversationController::class, 'messages']);
        Route::post('conversations/{conversation}/messages', [ConversationController::class, 'storeMessage']);
        Route::post('conversations/{conversation}/read', [ConversationController::class, 'markRead']);
        Route::get('messages/{message}/attachment', [ConversationController::class, 'downloadAttachment']);

        Route::get('notifications', [NotificationController::class, 'index']);
        Route::post('notifications/read-all', [NotificationController::class, 'markAllRead']);
        Route::patch('notifications/{notification}', [NotificationController::class, 'update']);

        Route::post('media', [MediaController::class, 'store']);
        Route::get('media/my', [MediaController::class, 'mine']);
        Route::get('media/{media}', [MediaController::class, 'show']);
        Route::put('media/{media}', [MediaController::class, 'update']);
        Route::delete('media/{media}', [MediaController::class, 'destroy']);
        Route::get('media/{media}/preview', [AdminMediaController::class, 'preview']);

        Route::get('admin/media', [AdminMediaController::class, 'index']);
        Route::get('admin/media/{media}', [AdminMediaController::class, 'show']);
        Route::post('admin/media/{media}/approve', [AdminMediaController::class, 'approve']);
        Route::post('admin/media/{media}/reject', [AdminMediaController::class, 'reject']);
        Route::post('admin/media/{media}/publish', [AdminMediaController::class, 'publish']);
        Route::post('admin/media/{media}/remove', [AdminMediaController::class, 'remove']);

        Route::post('showreels/playback', [ShowreelController::class, 'playback']);
        Route::post('livekit/token', [LiveKitController::class, 'store']);
    });
});

Route::get('talent', [LegacyCatalogController::class, 'talent']);
Route::get('studios', [LegacyCatalogController::class, 'studios']);
Route::get('projects', [LegacyCatalogController::class, 'projects']);
Route::get('services', [LegacyCatalogController::class, 'services']);
Route::post('contact', [ContactController::class, 'store'])->middleware('throttle:auth');
