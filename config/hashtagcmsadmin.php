<?php

$activeTheme = 'modern';
try {
    if (function_exists('session') && session()->has('ADMIN_THEME')) {
        $activeTheme = session('ADMIN_THEME');
    }
} catch (\Exception $e) {
    // Session might not be available during early boot or CLI
}

return [
    'cmsInfo' => [
        'defaultPage' => 'dashboard',
        'site_label' => '#CMS - Admin',
        // Where the admin panel lives (default /admin). Set HASHTAGCMS_ADMIN_BASE_PATH=/cms-admin to move it.
        'base_path' => '/' . trim((string) env('HASHTAGCMS_ADMIN_BASE_PATH', 'admin'), '/'),
        'version' => env('BE_RESOURCE_VERSION', '010120271200'),
        'theme' => "hashtagcms::be.$activeTheme",
        'theme_assets' => "assets/hashtagcms/be/$activeTheme",
        'app_url' => env('ADMIN_APP_URL', env('APP_URL')),
        'resource_dir' => "be/$activeTheme",
        'media_path' => '/storage/media', //media path
        // Width of the open left menu: pixels (280) or a CSS length (18rem).
        'left_menu_width' => env('HASHTAGCMS_ADMIN_LEFT_MENU_WIDTH', '200'),
        'show_delete_popup' => true,
        'show_download_button' => true,
        'records_per_page' => 20,
        /**
         * Enable verbose debug logging for the CmsModuleInfo middleware.
         * When enabled, every admin request logs module resolution, user permission
         * checks, and access denials to the Laravel log.
         *
         * Leave OFF in production to avoid flooding logs.
         * Enable via .env: CMS_DEBUG_LOGGING=true
         */
        'debug_logging' => env('CMS_DEBUG_LOGGING', false),
        'action_field_title' => ['label' => 'Action', 'key' => 'action'],
        'action_as_ajax' => ['delete', 'approve', 'publish_status'],
        'make_field_as_link' => [
            ['key' => 'id', 'action' => 'edit'],
            [
                'key' => 'publish_status',
                'action' => 'publish',
                'css_0' => 'text-warning fa fa-circle-o',
                'css_1' => 'text-success fa fa-check-square-o'
            ]
        ],
        'action_icon_css' => [
            'edit' => 'fa fa-edit',
            'delete' => 'fa fa-trash-o',
            'approve' => 'glyphicon glyphicon-ok',
            'loading' => 'fa-spinner fa-pulse fa-fw',
        ],
        /**
         * Moved to database: Admin -> Settings -> Module Types
         */
        /*'module_types' => ['Static', 'Query', 'Service', 'Custom', 'QueryService', 'UrlService', 'ServiceLater'], */
    ],
    'media' => [
        'upload_path' => 'media', // /storage/app/public/media  >_ php artisan storage:link (both installers make the link)
        // The disk uploads are saved on. Empty: the app's default disk, except that Laravel's private `local` disk
        // becomes `public`, because uploads are served from /storage/media.
        'disk' => env('HASHTAGCMS_MEDIA_DISK', ''),
        // File types an admin upload may have (comma-separated or an array). Anything else is refused, so a .php
        // or .html file can never land in public storage. Empty means the default list in UploadManager.
        'allowed_extensions' => env('HASHTAGCMS_UPLOAD_ALLOWED_EXTENSIONS', ''),
    ],
    'imageSupportedByBrowsers' => ['apng', 'avif', 'gif', 'jpg', 'jpeg', 'jfif', 'pjpeg', 'pjp', 'png', 'svg', 'webp', 'bmp', 'ico', 'cur', 'tif', 'tiff'],
    'chartPages' => 10,
    'json_query_in_query_module' => false, // Enable/Disable JSON query in query module, 
    'permissions' => [
        'module_cache_ttl' => 60 * 60 * 24,
        'cache_key_prefix' => 'cms_permissions_',
        'cache_ttl' => 0, //60 * 60 * 24, // 24 hours
        // Actions a read-only module grant still allows. Every other action (edit, delete, publish, approve and
        // your own permissions) is refused on a read-only grant. See docs: "Adding your own permission".
        'readonly_actions' => ['read', 'download'],
    ],
    // example: 
    // {
    //     "from": "users",
    //     "select": "id, name, email",
    //     "where": [
    //         ["id", "=", 1]
    //     ],
    //     "orderBy": ["id", "desc"],
    //     "limit": 1
    // }

];
