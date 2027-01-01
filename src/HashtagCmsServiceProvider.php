<?php

namespace HashtagCms;

use Illuminate\Routing\Router;
use HashtagCms\Core\Utils\LazyLoadingGuard;
use Illuminate\Support\ServiceProvider;
use Illuminate\Http\Exceptions\PostTooLargeException;
use Illuminate\Contracts\Debug\ExceptionHandler;
use HashtagCms\Console\Commands\CmsFrontendControllerCommand;
use HashtagCms\Console\Commands\CmsInstall;
use HashtagCms\Console\Commands\CmsModuleControllerCommand;
use HashtagCms\Console\Commands\CmsModuleCreateCommand;
use HashtagCms\Console\Commands\CmsModuleModelCommand;
use HashtagCms\Console\Commands\CmsModuleValidatorCommand;
use HashtagCms\Console\Commands\CmsLanguageInstall;
use HashtagCms\Console\Commands\CmsValidatorCommand;
use HashtagCms\Console\Commands\Cmsversion;
use HashtagCms\Console\Commands\CmsVersionBump;
use HashtagCms\Console\Commands\CmsUpgradeCheck;
use HashtagCms\Console\Commands\ImportDatabaseData;
use HashtagCms\Console\Commands\ExportDatabaseData;
use HashtagCms\Console\Commands\SetupStandalone;
use HashtagCms\Console\Commands\CmsShowInstructions;
use HashtagCms\Console\Commands\CmsAdminPanelTestCommand;
use HashtagCms\Core\Middleware\Admin\BeMiddleware;
use HashtagCms\Core\Middleware\Admin\CmsModuleInfo;
use HashtagCms\Core\Middleware\Api\Etag;
use HashtagCms\Core\Middleware\FeMiddleware;
use HashtagCms\Core\Providers\Admin\AdminServiceProvider;
use HashtagCms\Core\Providers\FeServiceProvider;
use Illuminate\Routing\Events\RouteMatched;
use Illuminate\Support\Facades\Event;
use HashtagCms\Services\AnalyticsLogger;
use HashtagCms\Events\UserVisit;
use HashtagCms\Listeners\RecordUserVisit;
use HashtagCms\Events\CopyLangData;
use HashtagCms\Listeners\ProcessLangCopy;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Mail;
use HashtagCms\Core\Mail\PhpMailTransport;
use HashtagCms\Core\Auth\ExternalApiUserProvider;
use HashtagCms\Console\Commands\RegisterModules;
use HashtagCms\Console\Commands\CmsInstallUnlock;
use HashtagCms\Console\Commands\CmsPackagesRegister;
use HashtagCms\Console\Commands\CmsStart;
use HashtagCms\Listeners\ExportLogEntry;
use Illuminate\Log\Events\MessageLogged;

class HashtagCmsServiceProvider extends ServiceProvider
{
    /** Whether registerPublishing() already ran. */
    private bool $publishingRegistered = false;

    protected $groupName = 'hashtagcms';

    /**
     * Perform post-registration booting of services.
     *
     * @return void
     */
    public function boot()
    {
        $this->useMailFallback();

        // N+1 guard for HashtagCMS's own models (see LazyLoadingGuard): throws in local/testing, logs in production.
        LazyLoadingGuard::register(
            (bool) config('hashtagcms.lazy_loading.prevent', true),
            (string) config('hashtagcms.lazy_loading.action', 'auto'),
            (string) $this->app->environment()
        );

        //Register Custom User Provider for External API
        Auth::provider('hashtagcms_external_api', function ($app, array $config) {
            return new ExternalApiUserProvider();
        });
        $this->useSessionUserProviderForExternalApi();

        //Register Event Listener

        Event::listen(UserVisit::class, RecordUserVisit::class);
        Event::listen(CopyLangData::class, ProcessLangCopy::class);
        // Queue worker heartbeat: the copy screens use the queue only while a worker is running (RunMode).
        Event::listen(\Illuminate\Queue\Events\Looping::class, fn ($e) => \HashtagCms\Queue\RunMode::recordHeartbeat($e->connectionName));
        Event::listen(\Illuminate\Queue\Events\JobProcessing::class, fn ($e) => \HashtagCms\Queue\RunMode::recordHeartbeat($e->connectionName));
        // Site Cloner progress: these keep the job status that site/getCloneStatus answers (they were never registered,
        // so a queued clone stayed "queued" forever).
        Event::listen(\HashtagCms\Events\SiteCloner\SiteCloningStarted::class, \HashtagCms\Listeners\SiteCloner\HandleSiteCloningStarted::class);
        Event::listen(\HashtagCms\Events\SiteCloner\SiteCloningProgress::class, \HashtagCms\Listeners\SiteCloner\HandleSiteCloningProgress::class);
        Event::listen(\HashtagCms\Events\SiteCloner\SiteCloningCompleted::class, \HashtagCms\Listeners\SiteCloner\HandleSiteCloningCompleted::class);
        Event::listen(\HashtagCms\Events\SiteCloner\SiteCloningFailed::class, \HashtagCms\Listeners\SiteCloner\HandleSiteCloningFailed::class);

        // Data change webhooks: only when at least one is configured.
        if (! empty(config('hashtagcms.events.webhooks'))) {
            Event::listen(\HashtagCms\Events\CmsDataChanged::class, \HashtagCms\Listeners\SendCmsWebhooks::class);
        }

        // External log export (Graylog / Last9 / ...). Disabled by default;
        // only registers a listener when CMS_LOG_EXPORT_ENABLED=true so
        // installs that don't use it pay zero overhead.
        if (config('hashtagcmslog.enabled')) {
            Event::listen(MessageLogged::class, ExportLogEntry::class);
        }

        //Flush Analytics buffer on termination
        $this->app->terminating(function () {
            app(AnalyticsLogger::class)->flush();
        });

        //More providers for admin and frontend
        $this->app->register(AdminServiceProvider::class);
        $this->app->register(FeServiceProvider::class);

        //Middleware for Admin
        $router = $this->app->make(Router::class);
        $router->aliasMiddleware('cmsInterceptor', BeMiddleware::class);
        $router->aliasMiddleware('cmsModuleInfo', CmsModuleInfo::class);
        // Guests on admin pages go to {admin}/login: run before Laravel's own auth check, which sends them to /login.
        // (Laravel 13's HTTP kernel, which this package requires, always has addToMiddlewarePriorityBefore.)
        $kernel = $this->app->make(\Illuminate\Contracts\Http\Kernel::class);
        $kernel->addToMiddlewarePriorityBefore(
            \Illuminate\Contracts\Auth\Middleware\AuthenticatesRequests::class,
            \HashtagCms\Core\Middleware\Admin\RedirectGuestToAdminLogin::class
        );

        //Middleware for Frontend
        $router->aliasMiddleware('interceptor', FeMiddleware::class);
        $router->aliasMiddleware('etag', Etag::class);

        $this->loadTranslationsFrom(__DIR__ . '/../resources/lang', 'hashtagcms');
        $this->loadViewsFrom(__DIR__ . '/../resources/views', 'hashtagcms');
        $this->loadMigrationsFrom(__DIR__ . '/../database/migrations');

        // Register a callback to load routes after application routes
        $this->app->booted(function () {
            $this->loadHashtagRoutes();
        });

        // Publishing is only necessary when using the CLI.
        if ($this->app->runningInConsole()) {
            $this->bootForConsole();
        }


        // Register all package commands in one place
        $this->registerPackageCommands();

        // A themed "Page not found" for the frontend (it was Laravel's bare "404 | Not Found"). Left to Laravel when the
        // request wants JSON, is for the admin or the API, or the app has its own resources/views/errors/404.blade.php.
        // Publish/override: resources/views/vendor/hashtagcms/fe/errors/404.blade.php.
        $this->app->make(ExceptionHandler::class)->renderable(
            function (\Symfony\Component\HttpKernel\Exception\NotFoundHttpException $e, $request) {
                try {
                    if ($request->expectsJson() || $request->ajax() || view()->exists('errors.404')) {
                        return null;
                    }
                    $path = trim($request->path(), '/');
                    $admin = trim((string) config('hashtagcmsadmin.cmsInfo.base_path', 'admin'), '/');
                    $api = trim((string) config('hashtagcmsapi.route_prefix', 'api/hashtagcms'), '/');
                    foreach ([$admin, $api, 'install'] as $prefix) {
                        if ($prefix !== '' && ($path === $prefix || str_starts_with($path, $prefix.'/'))) {
                            return null;
                        }
                    }

                    return response()->view('hashtagcms::fe.errors.404', ['path' => $path], 404);
                } catch (\Throwable $ignored) {
                    return null;
                }
            }
        );

        // Handle oversized POST/upload requests gracefully site-wide.
        // Laravel's built-in ValidatePostSize middleware throws PostTooLargeException
        // BEFORE StartSession runs, so withErrors()/session flash is unreliable.
        // We use a URL query param instead — no session dependency.
        $this->app->make(ExceptionHandler::class)->renderable(
            function (PostTooLargeException $e, $request) {
                $maxSize = ini_get('post_max_size') ?: ini_get('upload_max_filesize') ?: '(unknown)';
                $message = "The uploaded file is too large. Maximum allowed size is {$maxSize}. Please reduce the file size and try again.";

                // AJAX / fetch — return structured JSON
                if ($request->expectsJson() || $request->ajax()) {
                    return response()->json([
                        'isSaved' => false,
                        'success' => false,
                        'message' => $message,
                        'errors'  => ['img_preview' => [$message]],
                    ], 413);
                }

                // Regular form POST — redirect back with error in the URL query string
                // so it survives the redirect without needing a started session.
                // Validate Referer host to prevent open redirects.
                $referer = $request->headers->get('referer');
                $refererHost = $referer ? parse_url($referer, PHP_URL_HOST) : null;
                $backUrl = ($referer && $refererHost === $request->getHost()) ? $referer : url('/');
                $separator = str_contains($backUrl, '?') ? '&' : '?';
                return redirect($backUrl . $separator . '_upload_error=' . urlencode($message));
            }
        );

    }

    /**
     * Register any package services.
     *
     * @return void
     */
    public function register()
    {
        $this->mergeConfigFrom(__DIR__ . '/../config/hashtagcms.php', $this->groupName);
        $this->mergeConfigFrom(__DIR__ . '/../config/hashtagcmsadmin.php', $this->groupName . 'admin');
        $this->mergeConfigFrom(__DIR__ . '/../config/hashtagcmscommon.php', $this->groupName . 'common');
        $this->mergeConfigFrom(__DIR__ . '/../config/hashtagcmsapi.php', $this->groupName . 'api');
        $this->mergeConfigFrom(__DIR__ . '/../config/hashtagcmslog.php', $this->groupName . 'log');

        $this->app->singleton(\HashtagCms\Core\Logging\LogExportManager::class);

        // Register the service the package provides.
        $this->app->singleton('hashtagcms', function ($app) {
            return new HashtagCms;
        });

        //Bind AnalyticsLogger as Singleton
        $this->app->singleton(AnalyticsLogger::class, function ($app) {
            return new AnalyticsLogger();
        });
    }

    /**
     * Get the services provided by the provider.
     *
     * @return array
     */
    public function provides()
    {
        return ['hashtagcms'];
    }

    /**
     * Console-specific booting.
     *
     * @return void
     */
    protected function bootForConsole()
    {
        $this->registerPublishing();
    }

    /**
     * Registers the vendor:publish paths. Laravel only needs them on the command line, but the browser installer
     * (/install) publishes assets too, so it calls this before running vendor:publish.
     *
     * @return void
     */
    /**
     * When SMTP is not set up, e-mail (such as password reset links) goes out through PHP's mail() instead.
     *
     *  - MAIL_MAILER=smtp: SMTP first, then "mail" when SMTP is not set up or the server cannot be reached.
     *  - MAIL_MAILER=log in production: "mail", because the log mailer writes every message, reset links included,
     *    into the logs (which may be shipped to Graylog or Last9).
     *  - Any other mailer (ses, postmark, array, log outside production, ...) is left as it is.
     *
     * HASHTAGCMS_MAIL_FALLBACK=none turns this off. The "mail" mailer can also be chosen directly: MAIL_MAILER=mail.
     */
    protected function useMailFallback(): void
    {
        Mail::extend('mail', fn () => new PhpMailTransport());
        if (config('mail.mailers.mail') === null) {
            config(['mail.mailers.mail' => ['transport' => 'mail']]);
        }

        if (config('hashtagcms.mail_fallback', 'mail') !== 'mail') {
            return;
        }
        $default = config('mail.default');
        if ($default === 'smtp') {
            // SMTP first; when it is not set up (nothing listens on Laravel's default 127.0.0.1:2525) or cannot be
            // reached, the connection fails at once and the message goes through mail().
            config([
                'mail.mailers.htcms_smtp_then_mail' => ['transport' => 'failover', 'mailers' => ['smtp', 'mail']],
                'mail.default' => 'htcms_smtp_then_mail',
            ]);
        } elseif ($default === 'log' && $this->app->environment('production')) {
            config(['mail.default' => 'mail']);
        }
    }

    public function registerPublishing()
    {
        if ($this->publishingRegistered) {
            return;
        }
        $this->publishingRegistered = true;

        // Publishing the configuration file.
        // php artisan vendor:publish --tag=hashtagcms.config
        $this->publishes([
            __DIR__ . '/../config/hashtagcms.php' => config_path('hashtagcms.php'),
            __DIR__ . '/../config/hashtagcmsadmin.php' => config_path('hashtagcmsadmin.php'),
            __DIR__ . '/../config/hashtagcmscommon.php' => config_path('hashtagcmscommon.php'),
            __DIR__ . '/../config/hashtagcmsapi.php' => config_path('hashtagcmsapi.php'),
            __DIR__ . '/../config/hashtagcmslog.php' => config_path('hashtagcmslog.php'),
        ], $this->groupName . '.config');

        // Publishing the views.
        // php artisan vendor:publish --tag=hashtagcms.views.frontend
        $this->publishes([
            __DIR__ . '/../resources/views/fe' => resource_path('views/vendor/hashtagcms/fe'),
            __DIR__ . '/../resources/lang' => resource_path('lang/vendor/hashtagcms'),
        ], $this->groupName . '.views.frontend');

        //Publishing the views for admin
        // php artisan vendor:publish --tag=hashtagcms.views.admin
        $this->publishes([
            __DIR__ . '/../resources/views/be' => resource_path('views/vendor/hashtagcms/be'),
        ], $this->groupName . '.views.admin');

        //Publishing the views for admin common
        // hashtagcms.views.admincommon
        $this->publishes([
            __DIR__ . '/../resources/views/be/modern/common' => resource_path('views/vendor/hashtagcms/be/modern/common'),
            __DIR__ . '/../resources/views/be/modern/index.blade.php' => resource_path('views/vendor/hashtagcms/be/modern/index.blade.php'),
        ], $this->groupName . '.views.admincommon');

        //Export view and js for admin and frontend
        // php artisan vendor:publish --tag=hashtagcms.views.all
        $this->publishes([
            __DIR__ . '/../resources/views/be' => resource_path('views/vendor/hashtagcms/be'),
            __DIR__ . '/../resources/views/fe' => resource_path('views/vendor/hashtagcms/fe'),
            __DIR__ . '/../resources/lang' => resource_path('lang/vendor/hashtagcms'),
            __DIR__ . '/../resources/assets' => resource_path('assets/hashtagcms'),

        ], $this->groupName . '.views.all');

        // Publishing assets.
        // php artisan vendor:publish --tag=hashtagcms.assets
        $this->publishes([
            __DIR__ . '/../public/assets' => public_path('assets/hashtagcms'),
            __DIR__ . '/../resources/assets/fe' => resource_path('assets/hashtagcms/fe'),
            __DIR__ . '/../resources/assets/be' => resource_path('assets/hashtagcms/be'),
            __DIR__ . '/../resources/assets/js' => resource_path('assets/hashtagcms/js'),
            __DIR__ . '/../resources/support' => resource_path('assets/hashtagcms/support'),
        ], $this->groupName . '.assets');

    }

    /**
     * With the external API on, a user who signs in through it exists only in the session. The default "eloquent"
     * provider looks the user up in the database on the next request, finds nothing, and signs them out again, so the
     * login seems to do nothing. Point the web guard at the session-backed provider unless the app chose another one.
     */
    protected function useSessionUserProviderForExternalApi(): void
    {
        if (!config('hashtagcms.externals.enable_external_api') || !config('hashtagcms.externals.session_user_provider', true)) {
            return;
        }
        $provider = config('auth.guards.web.provider');
        if ($provider && config("auth.providers.{$provider}.driver") === 'eloquent') {
            config(["auth.providers.{$provider}.driver" => 'hashtagcms_external_api']);
        }
    }

    /**
     * Register all package commands
     *
     * @return void
     */
    protected function registerPackageCommands()
    {
        $this->commands([
                // Core installation commands
            CmsInstall::class,
            CmsInstallUnlock::class,
            CmsPackagesRegister::class,
            CmsLanguageInstall::class,
            CmsValidatorCommand::class,
            RegisterModules::class, //added in 3.0.1

                // Code generation commands
            CmsModuleCreateCommand::class,
            CmsModuleModelCommand::class,
            CmsModuleControllerCommand::class,
            CmsModuleValidatorCommand::class,
            CmsFrontendControllerCommand::class,

                // Utility commands
            CmsStart::class,
            Cmsversion::class,
            CmsVersionBump::class,
            CmsUpgradeCheck::class,

            // Data management commands
            ImportDatabaseData::class,
            ExportDatabaseData::class,
            SetupStandalone::class,
            CmsShowInstructions::class,
            CmsAdminPanelTestCommand::class
            
        ]);
    }


    /**
     * Load routes
     * @return void
     */
    protected function loadHashtagRoutes()
    {
        // Load API routes
        $this->loadRoutesFrom(__DIR__ . '/routes/api.php');

        // Create a route filter to add additional middleware from config
        app('router')->matched(function (RouteMatched $event) {
            $route = $event->route;
            $middleware = $route->middleware();

            // If this route uses the 'interceptor' middleware (HashtagCms frontend routes)
            if (in_array('interceptor', $middleware)) {
                // Get additional middleware from config
                $additionalMiddleware = config('hashtagcms.additional_middleware', []);

                // If there are additional middleware defined, add them to the route
                if (!empty($additionalMiddleware) && is_array($additionalMiddleware)) {
                    foreach ($additionalMiddleware as $extraMiddleware) {
                        // Check if this middleware is already applied to avoid duplicates
                        if (!in_array($extraMiddleware, $route->middleware())) {
                            $route->middleware($extraMiddleware);
                        }
                    }
                }

                // Log the final middleware stack for debugging
            }
        });

        // Load web routes
        $this->loadRoutesFrom(__DIR__ . '/routes/web.php');
    }
}
