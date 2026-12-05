<?php

use Illuminate\Support\Facades\Route;
use HashtagCms\Core\Middleware\Api\EnsureAdminApiAccess;
use HashtagCms\Http\Controllers\Api\AuthController;
use HashtagCms\Http\Controllers\Api\CacheController;
use HashtagCms\Http\Controllers\Api\CommonController;
use HashtagCms\Http\Controllers\Api\Kpi\AnalyticsController;
use HashtagCms\Http\Controllers\Api\PasswordController;
use HashtagCms\Http\Controllers\Api\ServiceController;
use HashtagCms\Core\Middleware\Api\TrustInternalForwardedFor;

// Base prefix for all HashtagCMS API routes. Configurable via HASHTAGCMS_API_PREFIX.
$prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');

/**
 * Health check
 */
Route::get($prefix . '/health-check', [ServiceController::class, 'healthCheck']);

//'api', 'etag' - will add etag later
// TrustInternalForwardedFor runs before each route's throttle, so a trusted frontend's visitors are counted, not the frontend.
Route::middleware(['api', TrustInternalForwardedFor::class])->prefix($prefix . '/public')->group(function () {

    /**
     * Registration: V1
     */
    Route::middleware([config('hashtagcmsapi.throttle_register', 'throttle:5,1')])
        ->post('user/v1/register', [AuthController::class, 'register']);

    /**
     * Password reset: V1
     */
    Route::middleware([config('hashtagcmsapi.throttle_password', 'throttle:5,1')])->group(function () {
        Route::post('user/v1/password/forgot', [PasswordController::class, 'forgot']);
        Route::post('user/v1/password/reset', [PasswordController::class, 'reset']);
    });

    /**
     * Login: V1
     */
    Route::middleware([config('hashtagcmsapi.throttle_login', 'throttle:10,1')])
        ->post('user/v1/login', [AuthController::class, 'login']);

    /**
     * Site config
     */
    Route::get('configs/v1/site-configs', [ServiceController::class, 'siteConfigs']);

    /**
     * Load data
     */
    Route::get('sites/v1/load-data', [ServiceController::class, 'loadData']);

    /**
     * Load data for mobile
     */
    Route::get('sites/v1/load-data-mobile', [ServiceController::class, 'loadDataMobile']);

    /**
     * Load a module
     */
    Route::get('service/v1/load-module', [ServiceController::class, 'loadModule']);

    /**
     * Load a hook
     */
    Route::get('service/v1/load-hook', [ServiceController::class, 'loadHook']);

    /**
     * Blog: Get Latests
     */
    Route::get('sites/v1/blog/latests', [ServiceController::class, 'blogLatests']);

    /**
     * Blog: One story
     */
    Route::get('sites/v1/blog/story', [ServiceController::class, 'blogStory']);

    /**
     * Comments: List and Submit
     */
    Route::get('common/v1/comments', [CommonController::class, 'comments']);
    Route::middleware([config('hashtagcmsapi.throttle_comment', 'throttle:5,1')])
        ->post('common/v1/comment', [CommonController::class, 'comment']);

    /**
     * Analytics: Publish
     */
    Route::middleware([config('hashtagcmsapi.throttle_analytics', 'throttle:60,1')])
        ->post('kpi/v1/publish', [AnalyticsController::class, 'publish']);

    /**
     * Contact: Submit
     */
    Route::middleware([config('hashtagcmsapi.throttle_contact', 'throttle:5,1')])
        ->post('common/v1/contact', [CommonController::class, 'contact']);

    /**
     * Newsletter: Submit
     */
    $newsletterThrottle = config('hashtagcmsapi.throttle_newsletter', config('hashtagcmsapi.throttle_subscribe', 'throttle:10,1'));

    Route::middleware([$newsletterThrottle])
        ->post('common/v1/newsletter', [CommonController::class, 'subscribe']);

    /**
     * Legacy Callback for Newsletter
     * @deprecated Use /common/v1/newsletter
     */
    Route::middleware([$newsletterThrottle])
        ->post('common/v1/configure', [CommonController::class, 'subscribe']);

    /**
     * Legacy Callback for Subscribe
     * @deprecated Use /common/v1/newsletter
     */
    Route::middleware([$newsletterThrottle])
        ->post('common/v1/subscribe', [CommonController::class, 'subscribe']);

});

/**
 * Private routes (Admin/Staff Sanctum users only; recommended behind VPN)
 */
Route::middleware(['api', 'auth:sanctum', EnsureAdminApiAccess::class])
    ->prefix($prefix . '/private')
    ->group(function () {

        Route::middleware([config('hashtagcmsapi.throttle_admin', 'throttle:60,1')])->group(function () {
            /**
             * Cache: List Keys
             */
            Route::get('cache/v1/keys', [CacheController::class, 'index']);

            /**
             * Cache: Clear Site Config (POST preferred; GET kept for backwards compatibility)
             */
            Route::match(['post', 'get'], 'cache/v1/clear-site-config', [CacheController::class, 'clearSiteConfig']);

            /**
             * Cache: Clear Load Data
             */
            Route::match(['post', 'get'], 'cache/v1/clear-load-data', [CacheController::class, 'clearLoadData']);

            /**
             * Cache: Clear All
             */
            Route::match(['post', 'get'], 'cache/v1/clear-all', [CacheController::class, 'clearAll']);

            /**
             * Cache: Clear Key
             */
            Route::match(['post', 'get'], 'cache/v1/clear-key', [CacheController::class, 'clearKey']);
        });

    });

// Authentication
Route::middleware(['api', 'auth:sanctum'])->prefix($prefix . '/user')->group(function () {

    Route::get('v1/me', [AuthController::class, 'me']);

    // Token-validation endpoint (copy of v1/me). Behind auth:sanctum, so an
    // invalid/missing bearer token returns 401 and a valid one returns the user
    // — usable as an external token-introspection endpoint (e.g. by the
    // workflows SSO opaque driver).
    Route::get('v1/validate', [AuthController::class, 'validateToken']);

    Route::middleware([config('hashtagcmsapi.throttle_profile', 'throttle:5,1')])
        ->post('v1/profile', [AuthController::class, 'updateProfile']);

    Route::post('v1/logout', [AuthController::class, 'logout']);

});
