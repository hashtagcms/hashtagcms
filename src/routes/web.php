<?php

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Str;
use HashtagCms\Core\Middleware\EnsureInstallClaim;
use HashtagCms\Core\Middleware\EnsureNotInstalled;
use HashtagCms\Core\Attributes\ChangesData;
use HashtagCms\Core\Attributes\AdminAction;
use HashtagCms\Core\Policies\AdminAccess;
use HashtagCms\Facades\HashtagCms;

if (HashtagCms::isInstallationRoutesEnabled()) {
    $installer = config('hashtagcms.namespace') . "Http\Controllers\Installer\InstallController";
    // The installer's script, straight from the package, so /install works before any asset is published
    Route::get('/install/installer.js', $installer . '@script')->middleware([EnsureNotInstalled::class]);
    // The browser that opens /install first owns the install until it finishes (EnsureInstallClaim).
    Route::middleware([EnsureNotInstalled::class, 'web', EnsureInstallClaim::class])->group(function () use ($installer) {
        Route::get('/install', $installer . '@index');
        Route::post('/install/save', $installer . '@save');
        // Status check – safe before migrations have run
        Route::get('/install/status', $installer . '@status');
        // Trigger migrate + seed + publish from the browser (pre-auth, uses CSRF token from meta tag)
        Route::post('/install/run', $installer . '@runInstall');
        // Granular steps
        Route::post('/install/migrate', $installer . '@runMigrate');
        Route::post('/install/seed',    $installer . '@runSeed');
        Route::post('/install/publish', $installer . '@runPublish');
    });
}
// Get configuration values once outside the route to avoid calling on each request
$namespace = config('hashtagcms.namespace');
$appNamespace = app()->getNamespace();
$defaultPage = config('hashtagcmsadmin.cmsInfo.defaultPage', 'dashboard');
$adminBasePath = config('hashtagcmsadmin.cmsInfo.base_path', 'admin');
//Register Admin
Route::prefix($adminBasePath)->group(function () use ($namespace, $appNamespace, $defaultPage) {
    // The admin's own sign-in page, with forgot and reset password (Staff only), as in the Java edition. Before the
    // catch-all below, which would otherwise take /admin/login as a module.
    Route::middleware(['web'])->group(function () {
        $auth = \HashtagCms\Http\Controllers\AdminAuthController::class;
        Route::get('login', [$auth, 'login'])->name('admin.login');
        Route::post('login', [$auth, 'authenticate'])->middleware('throttle:10,1');
        Route::post('logout', [$auth, 'logout'])->name('admin.logout');
        Route::get('password/forgot', [$auth, 'forgot'])->name('admin.password.request');
        Route::post('password/email', [$auth, 'sendLink'])->middleware('throttle:5,1')->name('admin.password.email');
        Route::get('password/reset/{token}', [$auth, 'resetForm'])->name('admin.password.reset');
        Route::post('password/reset', [$auth, 'reset'])->middleware('throttle:10,1')->name('admin.password.update');
    });

    Route::get('/heartbeat', function () {
        return response()->json(['status' => 'alive']);
    })->middleware(['web', 'auth:sanctum'])->name('admin.heartbeat');

    Route::match(['get', 'post', 'delete'], '{controller?}/{method?}/{params?}', function (Request $request, $controller = '', $method = '', $params = null) use ($namespace, $appNamespace, $defaultPage) {

        // Set controller only once
        $controller = ($controller === '') ? $defaultPage : $controller;

        $methodType = $request->method();

        //Hashtag Controller
        $callable = $namespace . "Http\Controllers\\Admin\\" . str_replace('-', '', Str::title($controller)) . 'Controller';
        //App Controller
        $callableApp = $appNamespace . "Http\Controllers\\Admin\\" . str_replace('-', '', Str::title($controller)) . 'Controller';

        $controllerName = class_exists($callableApp) ? $callableApp : $callable;

        if (class_exists($controllerName)) {

            $method = ($method === '' && $methodType === 'GET') ? 'index' : $method;

            $callable = $controllerName . '@' . $method;
            $values = ($params !== null && $params !== '') ? explode('/', $params) : [];
            if (!method_exists($controllerName, $method)) {
                abort(404, "Method '{$method}' not found in {$controllerName}.");
            }
            $ref = new \ReflectionMethod($controllerName, $method);

            // Reject non-public, static, magic, or inherited framework base methods
            $disallowedMethods = [
                'middleware', 'getMiddleware', 'callAction',
                'authorize', 'authorizeForUser', 'authorizeResource',
                'dispatch', 'dispatchSync', 'validate', 'validateWith', 'validateWithBag',
                // Helpers from the admin traits: public so controllers and views can call them, but not actions.
                // getSupportedSiteLang/{site} would show another site's languages; the *Log ones open a connection.
                'infoLog', 'warnLog', 'errorLog', 'searchData', 'sortNow', 'populate', 'viewNow', 'getModuleInfo',
                'getSupportedSiteLang', 'getSupportedSitePlatform', 'getAvailableLang', 'pivotToArray', 'getViewNames',
                'siteAccessDenied',
            ];
            if (
                !$ref->isPublic() ||
                $ref->isStatic() ||
                $ref->isConstructor() ||
                $ref->isDestructor() ||
                str_starts_with($method, '__') ||
                // PHP method names ignore case, so the list is compared without it (INFOLOG is infoLog).
                in_array(strtolower($method), array_map('strtolower', $disallowedMethods), true) ||
                $ref->getDeclaringClass()->getName() === \Illuminate\Routing\Controller::class
            ) {
                abort(403, 'Method is not accessible.');
            }

            // The router answers GET too, and a GET carries no CSRF token: a method that changes data is refused unless it arrives as a form or a DELETE. Decided on the method that will run,
            // not on the address, so no spelling of the address ("events-", "Events") can get round it.
            if (in_array($methodType, ['GET', 'HEAD'], true) && ChangesData::appliesTo($ref)) {
                abort(405, 'This action changes data, so it must be sent as a form (POST) or DELETE, not opened as a link.', ['Allow' => 'POST, DELETE']);
            }

            // #[AdminAction('download')]: the method needs that permission on this module, checked before it runs.
            $adminAction = AdminAction::of($ref);
            if ($adminAction !== null && ! AdminAccess::allows($adminAction)) {
                abort(403, "You don't have permission to {$adminAction} in this module.");
            }

            $args = [];
            foreach ($ref->getParameters() as $param) {
                $type = $param->getType();
                // Assign URL segments to untyped or built-in scalar parameters (skip DI class types)
                if ($type === null || ($type instanceof \ReflectionNamedType && $type->isBuiltin())) {
                    if (!empty($values)) {
                        $args[$param->getName()] = array_shift($values);
                    }
                }
            }
            $values = array_merge($args, $values);

            try {
                // Only log in non-production environments
                if (app()->environment(['local', 'development', 'testing'])) {
                    Log::info('Admin route call', [
                        'method' => $methodType,
                        'controller' => $callable,
                        'parameters' => $values
                    ]);
                }

                return app()->call($callable, $values);

            } catch (
                \Illuminate\Database\Eloquent\ModelNotFoundException |
                \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface |
                \Illuminate\Validation\ValidationException |
                \Illuminate\Auth\Access\AuthorizationException $e
            ) {
                throw $e;
            } catch (\Exception $e) {
                Log::error('Admin route error', [
                    'controller' => $controllerName,
                    'method' => $method,
                    'message' => $e->getMessage(),
                    'trace' => $e->getTraceAsString()
                ]);

                // Don't expose error details in production
                if (app()->environment('production')) {
                    abort(500, 'Server Error');
                } else {
                    return [
                        'error' => $e->getMessage(),
                        'controller' => $controllerName,
                        'method' => $method
                    ];
                }
            }

        } else {
            abort(404);
        }

    })->middleware(['web', \HashtagCms\Core\Middleware\Admin\RedirectGuestToAdminLogin::class, 'auth:sanctum', 'cmsModuleInfo', 'cmsInterceptor'])->where('params', HashtagCms::getIgnoredPath());
});

if (HashtagCms::isRoutesEnabled()) {

    // The site's canonical URLs (config hashtagcms.seo.sitemap); before the catch-all so the CMS doesn't take it.
    Route::get('sitemap.xml', [\HashtagCms\Http\Controllers\SitemapController::class, 'index']);

    Route::match(['get', 'post', 'delete'], '{all?}', function (Request $request, $all = '/') {
        
        $infoLoader = app()->HashtagCms->infoLoader();

        $infoKeeper = $infoLoader->getInfoKeeper();

        $callable = $infoLoader->getAppCallable(); //Controller and method
        $values = $infoLoader->getAppCallableValue(); //controller params
        try {

            if ($callable != '') {
                return app()->call($callable, $values); //FrontendController@index, []
            } else {
                // Log with proper context
                Log::warning("No callable found for route", [
                    'path' => $request->path(),
                    'method' => $request->method()
                ]);

                try {
                    DB::connection()->getPdo();
                } catch (\Exception $e) {
                    Log::error('Database connection error', [
                        'message' => $e->getMessage()
                    ]);

                    // Don't expose error details in production
                    if (app()->environment(['production'])) {
                        abort(500, 'Server Error');
                    } else {
                        return "RouteError: I don't know what to process...";
                    }
                }

                return "RouteError: I don't know what to process...";
            }

        } catch (
            \Symfony\Component\HttpKernel\Exception\HttpExceptionInterface |
            \Illuminate\Validation\ValidationException |
            \Illuminate\Auth\AuthenticationException |
            \Illuminate\Auth\Access\AuthorizationException $exception
        ) {
            // abort(404), abort(503) etc. keep their status and error page (it was a 500 in production). A failed
            // validation goes back to the form with its errors and input (it was a JSON dump naming the controller).
            throw $exception;
        } catch (\Exception $exception) {
            // Don't expose error details in production
            if (app()->environment(['production'])) {
                Log::error('Frontend route error', [
                    'path' => $request->path(),
                    'message' => $exception->getMessage(),
                ]);
                abort(500, 'Server Error');
            } else {
                return [
                    'code' => method_exists($exception, 'getStatusCode') ? $exception->getStatusCode() : 500,
                    'message' => $exception->getMessage(),
                    'controller' => "$callable",
                ];
            }

        }

    })->where('all', HashtagCms::getIgnoredPath())->middleware(['web', 'interceptor']);
    
    // Authentication Routes...
    $loginController = class_exists($appNamespace . 'Http\Controllers\LoginController') ? $appNamespace . 'Http\Controllers\LoginController' : $namespace . 'Http\Controllers\LoginController';
    $logoutController = class_exists($appNamespace . 'Http\Controllers\LogoutController') ? $appNamespace . 'Http\Controllers\LogoutController' : $namespace . 'Http\Controllers\LogoutController';

    Route::get('login', $loginController . '@index')->name('login');
    Route::post('login', $loginController . '@index');
    Route::post('logout', $logoutController . '@logout')->name('logout');

    // Registration Routes...
    $registerController = class_exists($appNamespace . 'Http\Controllers\RegisterController') ? $appNamespace . 'Http\Controllers\RegisterController' : $namespace . 'Http\Controllers\RegisterController';
    Route::get('register', $registerController . '@index')->name('register');
    Route::post('register', $registerController . '@register');

    // Password Reset Routes...
    $passwordController = class_exists($appNamespace . 'Http\Controllers\PasswordController') ? $appNamespace . 'Http\Controllers\PasswordController' : $namespace . 'Http\Controllers\PasswordController';
    Route::get('password/reset', $passwordController . '@index')->name('password.request');
    Route::post('password/email', $passwordController . '@email')->name('password.email');
    Route::get('password/reset/{token}', $passwordController . '@reset')->name('password.reset');
    Route::post('password/reset', $passwordController . '@update')->name('password.update');
}
