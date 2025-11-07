<?php

use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\FbAdDataController;
use App\Http\Controllers\Api\WorkflowController;
use App\Http\Controllers\Api\UserController;
use App\Http\Controllers\Api\PaymentController;
use App\Http\Controllers\Api\SubscriptionController;
use App\Http\Controllers\Api\WebhookController;
use App\Http\Controllers\Api\GeneralTaskController;
use App\Models\User;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Hash;
use Illuminate\Validation\ValidationException;

// Authentication Routes
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/logout', [AuthController::class, 'logout'])->middleware(['sanctum.shopify.auth']);
    Route::get('/me', [AuthController::class, 'me'])->middleware(['sanctum.shopify.auth']);
    Route::post('/refresh', [AuthController::class, 'refresh'])->middleware(['sanctum.shopify.auth']);
    Route::post('/forgot-password', [AuthController::class, 'forgotPassword']);
    Route::get('/redirect-to/reset-password',[AuthController::class, 'redirectToFrontend'])->name('password.reset');
    Route::post('/reset-password', [AuthController::class, 'resetPassword']);
});

// OAuth Routes
Route::prefix('auth')->group(function () {
    Route::get('/google', [AuthController::class, 'redirectToGoogle']);
    Route::get('/google/callback', [AuthController::class, 'handleGoogleCallback']);
    Route::get('/facebook', [AuthController::class, 'redirectToFacebook']);
    Route::get('/facebook/callback', [AuthController::class, 'handleFacebookCallback']);
    Route::get('/facebook/ads', [AuthController::class, 'redirectToFacebookAds'])->middleware(['sanctum.shopify.auth']);
    Route::get('/facebook/ads/callback', [AuthController::class, 'handleFacebookAdsCallback'])->name('meta.ads.callback');
    Route::get('/shopify', [AuthController::class, 'redirectToShopify'])->middleware(['sanctum.shopify.auth'])->name('shopify.redirect');
    Route::get('/shopify/callback', [AuthController::class, 'handleShopifyCallback'])->name('api.shopify.callback');
    Route::delete('/connection/{connection_id}', [AuthController::class, 'destroyConnection'])->middleware(['sanctum.shopify.auth']);
});

Route::get('/all-plans', [SubscriptionController::class, 'showAllProducts']);
Route::post('/contact-us', [GeneralTaskController::class, 'storeMessage']);

// Protected Routes
Route::middleware(['sanctum.shopify.auth'])->group(function () {
    // User Routes
    Route::get('/user', function (Request $request) {
        return response()->json([
            'success' => true,
            'message' => 'User profile retrieved successfully',
            'data' => $request->user(),
            'meta' => [
                'timestamp' => now()->toISOString(),
                'version' => '1.0'
            ]
        ]);
    });
    // Route::post('/create-jwt-token', [GeneralTaskController::class, 'createJwtToken']);

    Route::post('/user/update-details',[UserController::class, 'updateDetails']);
    Route::get('/user/shopify-stores',[UserController::class, 'fetchShopifyAccounts']);
    Route::get('/user/facebook-pages',[UserController::class, 'fetchMetaPages']);

    // FB Ad Data Routes (Chrome Plugin API)
    Route::prefix('fb-ad-data')->group(function () {
        Route::post('/scrap-ad', [FbAdDataController::class, 'fetchAdData']);
        Route::post('/', [FbAdDataController::class, 'store']);
        Route::get('/', [FbAdDataController::class, 'index']);
        Route::get('/workflow/{workflowId}', [FbAdDataController::class, 'getByWorkflow']);
        Route::get('/stats', [FbAdDataController::class, 'stats']);
        Route::post('/workflow/{workflowId}/publish', [FbAdDataController::class, 'publishToPlatforms']);
    });

    // Workflow Routes
    Route::prefix('workflows')->group(function () {
        Route::get('/', [WorkflowController::class, 'index']);
        Route::get('/stats', [WorkflowController::class, 'stats']);
        Route::get('/{workflow}', [WorkflowController::class, 'show']);
        Route::delete('/{workflow}', [WorkflowController::class, 'destroy']);
    });

    // Manual N8N polling endpoints (rate-limited)
    Route::middleware('throttle:3,1')->get('/workflows/{id}/poll-n8n-content', [WorkflowController::class, 'pollN8NContent']);
    Route::middleware('throttle:3,1')->get('/workflows/{id}/poll-n8n-publish', [WorkflowController::class, 'pollN8NPublish']);

    // Payment Routes (commented out until controllers are created)
    Route::prefix('payments')->group(function () {
        Route::get('/', [PaymentController::class, 'index']);
        Route::post('/', [PaymentController::class, 'store']);
        Route::get('/{payment}', [PaymentController::class, 'show']);
    });

    // Subscription Routes (commented out until controllers are created)
    Route::prefix('subscriptions')->group(function () {
        Route::get('/', [SubscriptionController::class, 'index']);
        Route::post('/subscribe', [SubscriptionController::class, 'store'])->name('subscribe');
        Route::patch('/preview-prorated-plan', [SubscriptionController::class, 'previewUpgrade'])->name('upgrade.preview');
        Route::post('/upgrade-plan', [SubscriptionController::class, 'update'])->name('upgrade.plan');
        Route::post('/downgrade-plan', [SubscriptionController::class, 'downgradePlan'])->name('downgrade.plan');
        Route::post('/cancel-plan', [SubscriptionController::class, 'cancelPlan'])->name('cancel.plan');
        Route::post('/update/payment-method', [SubscriptionController::class, 'updatePaymentMethod'])->name('update.payment');
        Route::get('/{subscription}', [SubscriptionController::class, 'show']);
        Route::delete('/{subscription}', [SubscriptionController::class, 'cancel']);
        // Route::post('/create-customer', [SubscriptionController::class, 'createCustomer'])->name('create.customer');
        // Route::post('/create-transaction', [SubscriptionController::class, 'createTransaction'])->name('create.transaction');
    });
});

Route::prefix('webhooks')->group(function () {
    Route::post('/paddle', [WebhookController::class, 'handlePaddleWebhook']);
    Route::post('/n8n', [WebhookController::class, 'handleN8NWebhook']);
    Route::post('/shopify', [WebhookController::class, 'handleShopifyWebhook']);
    Route::post('/shopify/customers/redact', [WebhookController::class, 'handleShopifyWebhookCustomer']);
    Route::post('/shopify/shop/redact', [WebhookController::class, 'handleShopifyWebhookShop']);
});
