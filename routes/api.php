<?php

use App\Http\Controllers\Api\Admin\AffiliateManagementController;
use App\Http\Controllers\Api\Admin\ProjectManagementController;
use App\Http\Controllers\Api\AdminController;
use App\Http\Controllers\Api\AffiliateController;
use App\Http\Controllers\Api\AuthController;
use App\Http\Controllers\Api\CategoryController;
use App\Http\Controllers\Api\ClientReviewController;
use App\Http\Controllers\Api\CommentController;
use App\Http\Controllers\Api\ContactController;
use App\Http\Controllers\Api\EmailVerificationController;
use App\Http\Controllers\Api\LikeController;
use App\Http\Controllers\Api\PasswordResetController;
use App\Http\Controllers\Api\PostController;
use App\Http\Controllers\Api\PremiumProjectController;
use App\Http\Controllers\Api\PricingController;
use App\Http\Controllers\Api\ProjectController;
use App\Http\Controllers\Api\ProjectOrderController;
use App\Http\Controllers\Api\QuoteRequestController;
use App\Http\Controllers\Api\ServiceController;
use App\Http\Controllers\Api\SiteSettingsController;
use App\Http\Controllers\Api\SkillController;
use App\Http\Controllers\Api\SslCommerzController;
use App\Http\Controllers\Api\TagController;
use App\Http\Controllers\Api\UserController;
use Illuminate\Support\Facades\Route;

// ── Public routes ──────────────────────────────────────────
Route::get('/skills', [SkillController::class, 'index']);
Route::get('/projects', [ProjectController::class, 'index']);
Route::get('/projects/{project}', [ProjectController::class, 'show']);
Route::get('/categories', [CategoryController::class, 'index']);
Route::get('/tags', [TagController::class, 'index']);
Route::get('/posts', [PostController::class, 'index']);
Route::get('/posts/{slug}', [PostController::class, 'show']);
Route::post('/contacts', [ContactController::class, 'store'])->middleware('throttle:contacts');
Route::post('/quote-requests', [QuoteRequestController::class, 'store'])->middleware('throttle:quote-requests');
Route::get('/reviews', [ClientReviewController::class, 'index'])->middleware('throttle:reviews-read');
Route::post('/reviews', [ClientReviewController::class, 'store'])->middleware('throttle:reviews-submit');
Route::post('/posts/{id}/comments', [CommentController::class, 'store']);
Route::post('/posts/{id}/likes', [LikeController::class, 'toggle']);
Route::get('/services', [ServiceController::class, 'index']);
Route::get('/pricing', [PricingController::class, 'index']);
Route::get('/settings', [SiteSettingsController::class, 'index']);
Route::get('/premium-projects', [PremiumProjectController::class, 'index']);
Route::get('/premium-projects/{slug}', [PremiumProjectController::class, 'show']);

// Affiliate Resources, Safe Redirects & Dynamic Sitemap
Route::get('/affiliate/resources', [AffiliateController::class, 'resources']);
Route::get('/go/{slug}', [AffiliateController::class, 'redirect'])->middleware('throttle:affiliate-redirect');
Route::get('/go/{slug}/resolve', [AffiliateController::class, 'resolve'])->middleware('throttle:affiliate-resolve');
Route::get('/sitemap.xml', [AffiliateController::class, 'sitemap']);
Route::post('/sslcommerz/ipn', [SslCommerzController::class, 'ipn'])
    ->middleware('throttle:sslcommerz-ipn')
    ->name('sslcommerz.ipn');
Route::post('/sslcommerz/callback/success', [SslCommerzController::class, 'success'])
    ->middleware('throttle:sslcommerz-callback-success')
    ->name('sslcommerz.callback.success');
Route::post('/sslcommerz/callback/fail', [SslCommerzController::class, 'fail'])
    ->middleware('throttle:sslcommerz-callback-fail')
    ->name('sslcommerz.callback.fail');
Route::post('/sslcommerz/callback/cancel', [SslCommerzController::class, 'cancel'])
    ->middleware('throttle:sslcommerz-callback-cancel')
    ->name('sslcommerz.callback.cancel');
Route::middleware('auth:api')->group(function () {
    Route::post('/sslcommerz/checkout', [SslCommerzController::class, 'store'])
        ->middleware('throttle:sslcommerz-checkout')
        ->name('sslcommerz.checkout');
    Route::get('/sslcommerz/orders/{order_number}/status', [SslCommerzController::class, 'status'])
        ->middleware('throttle:sslcommerz-order-status')
        ->name('sslcommerz.orders.status');
});
Route::get('/orders/download/{download_token}', [ProjectOrderController::class, 'download'])
    ->name('premium-projects.download');
Route::get('/email/verify/{id}/{hash}', [EmailVerificationController::class, 'verify'])
    ->middleware('throttle:email-verify')
    ->name('verification.verify');
Route::post('/email/verification-notification', [EmailVerificationController::class, 'send'])
    ->middleware(['auth:sanctum,api', 'throttle:email-verification-send'])
    ->name('verification.send');

// ── Auth routes ──────────────────────────────────────────────
Route::prefix('auth')->group(function () {
    Route::post('/register', [AuthController::class, 'register']);
    Route::post('/login', [AuthController::class, 'login']);
    Route::post('/forgot-password', [PasswordResetController::class, 'forgotPassword'])->middleware('throttle:forgot-password');
    Route::post('/reset-password', [PasswordResetController::class, 'resetPassword']);
});

// ── Protected routes (any logged-in user) ─────────────────────
Route::middleware('auth:api')->group(function () {
    Route::post('/auth/logout', [AuthController::class, 'logout']);
    Route::post('/auth/refresh', [AuthController::class, 'refresh']);

    Route::prefix('user')->group(function () {
        Route::get('/dashboard', [UserController::class, 'dashboard']);
        Route::get('/orders/{order}/download', [UserController::class, 'downloadOrder'])
            ->name('user.orders.download');
        Route::get('/profile', [UserController::class, 'profile']);
        Route::put('/profile', [UserController::class, 'updateProfile']);
        Route::put('/change-password', [UserController::class, 'changePassword']);
    });
});

// ── Admin-only routes ─────────────────────────────────────────
Route::middleware(['auth:api', 'admin'])->prefix('admin')->group(function () {
    Route::get('/orders', [ProjectManagementController::class, 'orders']);
    Route::patch('/orders/{order}/payment-status', [ProjectManagementController::class, 'updateOrderPayment']);
    Route::post('/orders/{order}/refund', [ProjectManagementController::class, 'refundOrder']);

    Route::get('/premium-projects', [ProjectManagementController::class, 'index']);
    Route::post('/premium-projects', [ProjectManagementController::class, 'store']);
    Route::get('/premium-projects/{project}', [ProjectManagementController::class, 'show']);
    Route::put('/premium-projects/{project}', [ProjectManagementController::class, 'update']);
    Route::patch('/premium-projects/{project}', [ProjectManagementController::class, 'update']);
    Route::delete('/premium-projects/{project}', [ProjectManagementController::class, 'destroy']);
    Route::get('/premium-projects/{project}/pricing-tiers', [ProjectManagementController::class, 'pricingTiers']);
    Route::post('/premium-projects/{project}/pricing-tiers', [ProjectManagementController::class, 'storePricingTier']);
    Route::get('/premium-projects/{project}/pricing-tiers/{tier}', [ProjectManagementController::class, 'showPricingTier']);
    Route::put('/premium-projects/{project}/pricing-tiers/{tier}', [ProjectManagementController::class, 'updatePricingTier']);
    Route::patch('/premium-projects/{project}/pricing-tiers/{tier}', [ProjectManagementController::class, 'updatePricingTier']);
    Route::delete('/premium-projects/{project}/pricing-tiers/{tier}', [ProjectManagementController::class, 'destroyPricingTier']);

    Route::get('/users', [AdminController::class, 'index']);
    Route::get('/users/{user}', [AdminController::class, 'show']);
    Route::put('/users/{user}', [AdminController::class, 'update']);
    Route::delete('/users/{user}', [AdminController::class, 'destroy']);
    Route::patch('/users/{user}/status', [AdminController::class, 'toggleStatus']);

    // Skills
    Route::get('/skills', [SkillController::class, 'index']);
    Route::post('/skills', [SkillController::class, 'store']);
    Route::put('/skills/{skill}', [SkillController::class, 'update']);
    Route::delete('/skills/{skill}', [SkillController::class, 'destroy']);

    // Categories
    Route::get('/categories', [CategoryController::class, 'index']);
    Route::post('/categories', [CategoryController::class, 'store']);
    Route::put('/categories/{category}', [CategoryController::class, 'update']);
    Route::delete('/categories/{category}', [CategoryController::class, 'destroy']);

    // Tags
    Route::get('/tags', [TagController::class, 'index']);
    Route::post('/tags', [TagController::class, 'store']);
    Route::delete('/tags/{tag}', [TagController::class, 'destroy']);

    // Projects
    Route::get('/projects', [ProjectController::class, 'index']);
    Route::post('/projects', [ProjectController::class, 'store']);
    Route::put('/projects/{project}', [ProjectController::class, 'update']);
    Route::delete('/projects/{project}', [ProjectController::class, 'destroy']);

    // Posts
    Route::get('/posts', [PostController::class, 'adminIndex']);
    Route::post('/posts', [PostController::class, 'store']);
    Route::put('/posts/{post}', [PostController::class, 'update']);
    Route::delete('/posts/{post}', [PostController::class, 'destroy']);

    // Comments
    Route::get('/comments', [CommentController::class, 'index']);
    Route::patch('/comments/{comment}/approve', [CommentController::class, 'approve']);
    Route::delete('/comments/{comment}', [CommentController::class, 'destroy']);

    // Client Reviews Moderation
    Route::get('/reviews', [ClientReviewController::class, 'adminIndex']);
    Route::patch('/reviews/{review}/approve', [ClientReviewController::class, 'approve']);
    Route::patch('/reviews/{review}/reject', [ClientReviewController::class, 'reject']);
    Route::delete('/reviews/{review}', [ClientReviewController::class, 'destroy']);

    // Contacts / Messages
    Route::get('/contacts', [ContactController::class, 'index']);
    Route::get('/messages', [ContactController::class, 'index']);
    Route::patch('/contacts/{contact}/read', [ContactController::class, 'markRead']);
    Route::delete('/contacts/{contact}', [ContactController::class, 'destroy']);
    Route::patch('/messages/{contact}/read', [ContactController::class, 'markRead']);
    Route::delete('/messages/{contact}', [ContactController::class, 'destroy']);

    // Site Settings
    Route::get('/settings', [SiteSettingsController::class, 'index']);
    Route::put('/settings', [SiteSettingsController::class, 'update']);

    // Services
    Route::get('/services', [ServiceController::class, 'index']);
    Route::post('/services', [ServiceController::class, 'store']);
    Route::put('/services/{service}', [ServiceController::class, 'update']);
    Route::delete('/services/{service}', [ServiceController::class, 'destroy']);

    // Pricing Plans
    Route::get('/pricing', [PricingController::class, 'index']);
    Route::post('/pricing', [PricingController::class, 'store']);
    Route::put('/pricing/{plan}', [PricingController::class, 'update']);
    Route::delete('/pricing/{plan}', [PricingController::class, 'destroy']);

    // Affiliate Resources, Links & Click Analytics
    Route::prefix('affiliate')->group(function () {
        Route::get('/stats', [AffiliateManagementController::class, 'stats']);
        Route::get('/resources', [AffiliateManagementController::class, 'indexResources']);
        Route::post('/resources', [AffiliateManagementController::class, 'storeResource']);
        Route::put('/resources/{resource}', [AffiliateManagementController::class, 'updateResource']);
        Route::patch('/resources/{resource}', [AffiliateManagementController::class, 'updateResource']);
        Route::delete('/resources/{resource}', [AffiliateManagementController::class, 'destroyResource']);

        Route::get('/links', [AffiliateManagementController::class, 'indexLinks']);
        Route::post('/links', [AffiliateManagementController::class, 'storeLink']);
        Route::put('/links/{link}', [AffiliateManagementController::class, 'updateLink']);
        Route::patch('/links/{link}', [AffiliateManagementController::class, 'updateLink']);
        Route::delete('/links/{link}', [AffiliateManagementController::class, 'destroyLink']);
    });
});
