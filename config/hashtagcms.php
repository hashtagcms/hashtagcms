<?php

return [
    'namespace' => 'HashtagCms\\',
    /*
     * The site (by its context) to serve when a request's domain matches no site's Domain and is not in 'domains'
     * below. A request finds its site by the site's Domain first (the installer sets it), so this is a fallback.
     */
    'context' => env('CONTEXT', 'hashtagcms'),
    /*
     * Browser installer: the browser that opens /install first owns the install. A claim it leaves unused for this
     * many minutes lapses, and the next browser to open /install gets it ("php artisan cms:install-unlock" frees it
     * at once).
     */
    /*
     * E-mail when SMTP is not set up: "mail" sends through PHP's mail() (php.ini sendmail_path) when MAIL_MAILER is
     * smtp and the SMTP server is not set up or cannot be reached, and replaces the log mailer in production (it
     * would write reset links into the logs). "none" leaves Laravel's mail settings alone.
     */
    'mail_fallback' => env('HASHTAGCMS_MAIL_FALLBACK', 'mail'),
    'installer' => [
        'claim_minutes' => (int) env('HTCMS_INSTALLER_CLAIM_MINUTES', 30),
        // The browser installer tells the makers of HashtagCMS that it was opened, and the site's name, address and
        // version when the install finishes. false sends nothing.
        'tracking' => (bool) env('HASHTAGCMS_INSTALL_TRACKING', true),
    ],
    'info' => [
        'view_folder' => 'hashtagcms::fe',
        'site_name' => 'Hashtag CMS',
        'base_path' => '',
        'theme' => 'fe.default',
        /***
         * In case you want to set up a different CDN
         * for the different site
         */
        /*'assets_path'=>array("dev.hashtagcms.com"=>array('base_url'=>env('ASSET_URL', 'https://images.hashtagcms.org/media'),
                                    'base_path'=>'/assets/hashtagcms/fe',
                                    'js'=>'js', 'css'=>'css', 'image'=>'img')
        ),*/
        'assets_path' => [
            'base_url' => env('ASSET_URL', ''),
            'base_path' => '/assets/hashtagcms/fe',
            'js' => 'js',
            'css' => 'css',
            'image' => 'img'
        ],
        'media_path' => '/storage/media',
        'records_per_page' => 20,
    ],
    /*
     * Frontend asset version: replaces %{version}% in theme/category header and footer content, and is added
     * as "?v=" by htcms_get_css_resource(), htcms_get_js_resource(), htcms_get_image_resource() and htcms_get_resource().
     * Empty means no version (and "?v=%{version}%" is dropped). Bump it with: php artisan cms:version-bump
     * It is a top-level key so that apps with an older published config/hashtagcms.php still get it.
     * ('info.version', if you set it in your own config, takes precedence.)
     */
    'fe_resource_version' => env('FE_RESOURCE_VERSION', ''),
    'media' => [
        'upload_path' => 'public/media',
        'http_path' => '/storage/media',
    ],
    'message' => [
        'zeroModuleSelected' => "<div style='margin: 100px; text-align: center; font-size: 70px; color:mediumvioletred'>There is no module assigned for this category</div>",
        'maintenance' => [
            'html' => "<div style='margin: 100px; text-align: center; font-size: 50px; color:mediumvioletred'>Site is under maintenance. Please check back later.</div>",
            'view' => '' // Example: 'hashtagcms::fe.maintenance'
        ]
    ],
    'redirect_with_message_design' => [
        'css_success' => 'alert alert-primary mb-0 appear',
        'css_error' => 'alert-danger alert mb-0 appear',
        'css_error_close_button' => 'fa fa-times',
        'error_close_text' => '',
    ],
    'blog_per_page' => 10,
    'more_categories_on_blog_listing' => [], //array("support")

    /**
     * This is necessary to run the same site on multiple domains.
     * When you want to run it via an external API, you need to have
     * the domain and context key combination here to operate the site.
     * Think of it as a virtual host. 
     * For example if you have a site with context 'htcms' and you want to run it on dev.hashtagcms.com
     * then you need to add it here as 'dev.hashtagcms.com' => 'htcms'.
     * A site's own Domain is tried first; the port and a leading "www." don't count here or there.
     */
    'domains' => [
        'dev.hashtagcms.com' => env('CONTEXT', 'hashtagcms'),
    ],
    /**
     * Additional middleware to be applied to all HashtagCms routes
     * Add middleware names that you want to apply to all HashtagCms routes
     * Example: ['auth', 'invite']
     */
    'additional_middleware' => [],
    /**
     * Custom modules: when true, a module's Data Handler (Class@method) runs only if the class implements
     * HashtagCms\Core\Contracts\CustomModuleHandler. When false (3.1.x default) unmarked classes still run,
     * with a deprecation warning in the log. A later release will make true the default.
     */
    'custom_module_strict' => env('HASHTAGCMS_CUSTOM_MODULE_STRICT', false),
    /**
     * Lazy loading guard (HashtagCMS models only, your app's models are never touched).
     * A relation on a HashtagCMS model that was not eager loaded (with()/load()) is an N+1 query. With prevent on,
     * action "auto" throws in local and testing so it is found early, and in production only logs a warning: the
     * relation still loads and the page works. "throw" or "log" force one behaviour. Set prevent to false to turn it off.
     */
    'lazy_loading' => [
        'prevent' => env('HASHTAGCMS_PREVENT_LAZY_LOADING', true),
        'action' => env('HASHTAGCMS_LAZY_LOADING_ACTION', 'auto'),
    ],
    /**
     * External API Configuration
     */
    'externals'=> array(
        'enable_external_api'=>env('HASHTAGCMS_ENABLE_EXTERNAL_API', false),
        /*
         * With the external API on, users who sign in through it are not in this app's database, so the default
         * "eloquent" user provider forgets them on the next request. When true, the web guard's provider is switched to
         * the session-backed "hashtagcms_external_api" provider automatically (only if it still uses "eloquent").
         */
        'session_user_provider' => env('HASHTAGCMS_EXTERNAL_SESSION_USER_PROVIDER', true),
        'external_api_cache_prefix' => env('HASHTAGCMS_EXTERNAL_API_CACHE_PREFIX', 'api_'),
        'external_api_base_url' => env('HASHTAGCMS_EXTERNAL_API_BASE_URL', env('APP_URL')),
        'config_api' => env('HASHTAGCMS_CONFIG_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/configs/v1/site-configs'),
        'data_api' => env('HASHTAGCMS_DATA_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/sites/v1/load-data'),
        'sitemap_api' => env('HASHTAGCMS_SITEMAP_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/sites/v1/sitemap'),
        'menus_api' => env('HASHTAGCMS_MENUS_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/sites/v1/menus'),
        'login_api' => env('HASHTAGCMS_LOGIN_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/user/v1/login'),
        'logout_api' => env('HASHTAGCMS_LOGOUT_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/user/v1/logout'),
        'user_me_api' => env('HASHTAGCMS_USER_ME_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/user/v1/me'),
        'user_profile_update_api' => env('HASHTAGCMS_USER_PROFILE_UPDATE_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/user/v1/profile'),
        'publish_api' => env('HASHTAGCMS_PUBLISH_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/kpi/v1/publish'),
        'contact_api' => env('HASHTAGCMS_CONTACT_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/common/v1/contact'),
        'subscribe_api' => env('HASHTAGCMS_SUBSCRIBE_API', env('HASHTAGCMS_EXTERNAL_API_BASE_URL') . '/api/hashtagcms/public/common/v1/subscribe'),
        'external_service_timeout' => env('HASHTAGCMS_EXTERNAL_SERVICE_TIMEOUT', 5), //in seconds
        'external_config_cache_ttl' => env('HASHTAGCMS_EXTERNAL_CONFIG_CACHE_TTL', 60), //in minutes
        'external_data_cache_ttl' => env('HASHTAGCMS_EXTERNAL_DATA_CACHE_TTL', 30), //in minutes
    ),
    /*
     * Service modules (data_handler URLs) are called by the server. Cloud metadata and link-local addresses are always
     * refused. allowed_hosts (comma separated, "*.example.com" for subdomains) limits calls to those hosts when set;
     * block_private also refuses loopback and private networks (off by default: modules often call the site's own API).
     */
    'service_urls' => [
        'allowed_hosts' => env('HASHTAGCMS_SERVICE_ALLOWED_HOSTS', ''),
        'block_private' => env('HASHTAGCMS_SERVICE_BLOCK_PRIVATE', false),
    ],
    /*
     * Data change events: HashtagCms\Events\CmsDataChanged fires after every admin create, update, delete, publish,
     * unpublish and sort. Webhooks POST it as JSON, signed with the secret (X-HashtagCMS-Signature: sha256=<hex HMAC
     * of the body>), through the queue with 3 tries. resources / actions: blank = all. One webhook from env:
     */
    'events' => [
        'webhooks' => array_values(array_filter([
            [
                'url' => env('HASHTAGCMS_WEBHOOK_URL'),
                'resources' => env('HASHTAGCMS_WEBHOOK_RESOURCES', ''),
                'actions' => env('HASHTAGCMS_WEBHOOK_ACTIONS', ''),
                'secret' => env('HASHTAGCMS_WEBHOOK_SECRET'),
            ],
        ], fn ($hook) => ! empty($hook['url']))),
        'webhook_timeout' => env('HASHTAGCMS_WEBHOOK_TIMEOUT', 5),
    ],
    /**
     * Queue for site clones started from Site Cloner (with a real QUEUE_CONNECTION such as database or redis).
     * With QUEUE_CONNECTION=sync the clone runs during the request.
     */
    'site_cloner_queue' => env('HASHTAGCMS_SITE_CLONER_QUEUE', 'default'),
    /**
     * How Site Cloner and the language copy run: auto (default: in the background when QUEUE_CONNECTION is a real
     * queue AND a queue worker is running, otherwise right now), queue (same check, the admin's stated preference)
     * or now (always in the request). Each admin can change it on those screens.
     */
    'copy_run_mode' => env('HASHTAGCMS_COPY_RUN_MODE', 'auto'),
    /**
     * SEO: one address per page. The default language and platform are left out of URLs (/blog, not /en/web/blog);
     * any other language or platform keeps both (/hi/web/blog). Every page gets a canonical link and, on a site with
     * more than one language, hreflang links (one per language plus x-default). The load-data API returns the same
     * as meta.canonicalUrl and meta.alternates. A canonical URL set on a category or page in the admin wins.
     * redirect_default_prefix: 301 any other spelling of a page's prefix (/en/web/blog, /web/blog, /hi/blog) and a
     * trailing slash to the canonical address (GET and HEAD frontend requests only).
     * The base of the URLs is the request's own host when it is the site's Domain, else the site's Domain; a site
     * prop named canonical_base (https://www.example.com) pins it, for example for a headless frontend elsewhere.
     * sitemap: serve /sitemap.xml, listing the same canonical URLs (with hreflang alternates). sitemap_cache_ttl:
     * minutes the frontend keeps the sitemap data (0 = build it on every request).
     */
    'seo' => [
        'redirect_default_prefix' => env('HASHTAGCMS_REDIRECT_DEFAULT_PREFIX', true),
        'hreflang' => env('HASHTAGCMS_HREFLANG', true),
        'sitemap' => env('HASHTAGCMS_SITEMAP', true),
        'sitemap_cache_ttl' => env('HASHTAGCMS_SITEMAP_CACHE_TTL', 60),
    ],
    /** Internal Cache */
    'enable_cache' => env('HASHTAGCMS_ENABLE_CACHE', true),
    // Namespace isolates all cache keys per project on a shared Redis server.
    // Defaults to APP_NAME if HASHTAGCMS_CACHE_NAMESPACE is not set.
    // Keys become "{namespace}:{source_type}:{key}" instead of "{source_type}_{key}".
    // Example: APP_NAME=MyProject  ->  myproject:cms:site_config_main
    'cache_namespace' => env('HASHTAGCMS_CACHE_NAMESPACE', env('APP_NAME', '')),
    'internal_cache_prefix' => env('HASHTAGCMS_INTERNAL_CACHE_PREFIX', 'cms_'),
    'database_cache_prefix' => env('HASHTAGCMS_DATABASE_CACHE_PREFIX', 'db_'),
    'external_source_cache_prefix' => env('HASHTAGCMS_EXTERNAL_SOURCE_CACHE_PREFIX', 'ex_'),
    'cache_site_config_ttl' => env('HASHTAGCMS_CACHE_SITE_CONFIG_TTL', 30), // In minutes. Determines how often site config is loaded from DB/API. ?clear_cache=true purges it, in debug mode or for a signed-in staff user.
];
