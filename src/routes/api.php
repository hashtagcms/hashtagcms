<?php

use Illuminate\Support\Facades\Route;
use HashtagCms\Core\Middleware\Api\EnsureAdminApiAccess;
use HashtagCms\Http\Controllers\Api\AuthController;
use HashtagCms\Http\Controllers\Api\CacheController;
use HashtagCms\Http\Controllers\Api\CommonController;
use HashtagCms\Http\Controllers\Api\Kpi\AnalyticsController;
use HashtagCms\Http\Controllers\Api\PasswordController;
use HashtagCms\Http\Controllers\Api\ServiceController;
use HashtagCms\Core\Middleware\Api\SingleValueParams;
use HashtagCms\Core\Utils\ApiThrottle;
use HashtagCms\Core\Middleware\Api\TrustInternalForwardedFor;

// Each throttle rule below counts on its own (see ApiThrottle), so one form cannot use up another's limit.
// Base prefix for all HashtagCMS API routes. Configurable via HASHTAGCMS_API_PREFIX.
$prefix = config('hashtagcmsapi.route_prefix', 'api/hashtagcms');


/**
 * Health check
 */
Route::get($prefix . '/health-check', [ServiceController::class, 'healthCheck']);

//'api', 'etag' - will add etag later
// TrustInternalForwardedFor runs before each route's throttle, so a trusted frontend's visitors are counted, not the frontend.
Route::middleware(['api', TrustInternalForwardedFor::class, SingleValueParams::class])->prefix($prefix . '/public')->group(function () {

    /**
     * Registration: V1
     */
    Route::middleware([ApiThrottle::rule('register', 'throttle:5,1')])
        ->post('user/v1/register', [AuthController::class, 'register']);

    /**
     * Password reset: V1
     */
    Route::middleware([ApiThrottle::rule('password', 'throttle:5,1')])->group(function () {
        Route::post('user/v1/password/forgot', [PasswordController::class, 'forgot']);
        Route::post('user/v1/password/reset', [PasswordController::class, 'reset']);
    });

    /**
     * Login: V1
     */
    Route::middleware([ApiThrottle::rule('login', 'throttle:10,1')])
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
     * Sitemap data (what /sitemap.xml lists), for a frontend on the external API
     */
    Route::get('sites/v1/sitemap', [ServiceController::class, 'sitemap']);

    /**
     * The menus made in Menu Manager
     */
    Route::get('sites/v1/menus', [ServiceController::class, 'menus']);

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
    Route::middleware([ApiThrottle::rule('comment', 'throttle:5,1')])
        ->post('common/v1/comment', [CommonController::class, 'comment']);

    /**
     * Analytics: Publish
     */
    Route::middleware([ApiThrottle::rule('analytics', 'throttle:60,1')])
        ->post('kpi/v1/publish', [AnalyticsController::class, 'publish']);

    /**
     * Contact: Submit
     */
    Route::middleware([ApiThrottle::rule('contact', 'throttle:5,1')])
        ->post('common/v1/contact', [CommonController::class, 'contact']);

    /**
     * Newsletter: Submit
     */
    $newsletterThrottle = ApiThrottle::rule('newsletter', (string) config('hashtagcmsapi.throttle_subscribe', 'throttle:10,1'));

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
Route::middleware(['api', 'auth:sanctum'])
    ->prefix($prefix . '/private')
    ->group(function () {

        // Cache: admins, or Staff whose role has the `clear-cache` permission.
        Route::middleware([EnsureAdminApiAccess::class.':clear-cache', ApiThrottle::rule('admin', 'throttle:60,1')])->group(function () {
            /**
             * Cache: List Keys
             */
            Route::get('cache/v1/keys', [CacheController::class, 'index']);

            /**
             * Cache: Clear Site Config. POST only: a GET can be fired by an image tag or a link preview
             */
            Route::post('cache/v1/clear-site-config', [CacheController::class, 'clearSiteConfig']);

            /**
             * Cache: Clear Load Data
             */
            Route::post('cache/v1/clear-load-data', [CacheController::class, 'clearLoadData']);

            /**
             * Cache: Clear All
             */
            Route::post('cache/v1/clear-all', [CacheController::class, 'clearAll']);

            /**
             * Cache: Clear Key
             */
            Route::post('cache/v1/clear-key', [CacheController::class, 'clearKey']);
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

    Route::middleware([ApiThrottle::rule('profile', 'throttle:5,1')])
        ->post('v1/profile', [AuthController::class, 'updateProfile']);

    Route::post('v1/logout', [AuthController::class, 'logout']);

});

/**
 * Anything else under the API prefix answers JSON: 405 when the path exists for another method (e.g. a GET on a
 * POST-only cache route), else 404. Without this, the frontend's catch-all answered with an HTML page.
 */
Route::any($prefix . '/{any}', function (\Illuminate\Http\Request $request) use ($prefix) {
    $allowed = [];
    foreach (Route::getRoutes() as $route) {
        if (str_contains($route->uri(), '{any}') || ! str_starts_with($route->uri(), trim($prefix, '/') . '/')) {
            continue;
        }
        foreach (array_diff($route->methods(), ['HEAD']) as $method) {
            if ($route->matches(\Illuminate\Http\Request::create($request->getPathInfo(), $method), false)) {
                $allowed[] = $method;
            }
        }
    }
    $allowed = array_values(array_unique($allowed));
    if ($allowed !== []) {
        return response()->json(['message' => 'Method not allowed. Use ' . implode(', ', $allowed) . '.', 'status' => 405], 405)
            ->header('Allow', implode(', ', $allowed));
    }

    return response()->json(['message' => 'Not found.', 'status' => 404], 404);
})->where('any', '.*')->middleware('api');
