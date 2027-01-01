<?php

return [
    /**
     * Base prefix for all HashtagCms API routes.
     * Change this to version or relocate the API, e.g. 'api/ve1/hashtagcms'.
     * Endpoints become {route_prefix}/public, {route_prefix}/private, {route_prefix}/user.
     */
    'route_prefix' => env('HASHTAGCMS_API_PREFIX', 'api/hashtagcms'),
    'login_session' => '+ 1 year',
    'login_session_expiry_format' => 'Y-m-d\TH:i:s.u\Z',
    'api_cache_enabled'=>env('HASHTAGCMS_API_CACHE_ENABLED', true),
    'cache_load_data_ttl'=>env('HASHTAGCMS_CACHE_LOAD_DATA_TTL', 14400), // 4 hours
    'cache_load_data_mobile_ttl'=>env('HASHTAGCMS_CACHE_LOAD_DATA_MOBILE_TTL', 14400), // 4 hours
    'cache_load_config_ttl'=>env('HASHTAGCMS_CACHE_LOAD_CONFIG_TTL', 14400), // 4 hours
    'cache_sitemap_ttl'=>env('HASHTAGCMS_CACHE_SITEMAP_TTL', 3600), // 1 hour
    'cache_menus_ttl'=>env('HASHTAGCMS_CACHE_MENUS_TTL', 3600), // 1 hour; a change in Menu Manager shows at once
    'cache_header_include'=>env('HASHTAGCMS_CACHE_HEADER_INCLUDE', ['x-api-secret','x-site','x-lang','x-platform','x-category','x-microsite']),
    'throttle_contact' => 'throttle:2,1', // 2 requests per minute
    'throttle_subscribe' => 'throttle:2,1', // 2 requests per minute
    'throttle_analytics' => 'throttle:100,1', // 100 requests per minute
    'throttle_admin' => 'throttle:60,1', // 60 requests per minute, basically for cache apis
    'throttle_profile' => 'throttle:5,1', // 5 requests per minute
    'throttle_login' => 'throttle:10,1', // 10 requests per minute
    'throttle_register' => 'throttle:5,1', // 5 requests per minute
    'throttle_comment' => 'throttle:5,1', // 5 requests per minute
    'throttle_password' => 'throttle:5,1', // 5 requests per minute, password forgot and reset
    // Shared secret for a trusted frontend (for example a Java frontend in api mode). A caller that sends it as
    // X-Htcms-Internal-Key may pass the visitor's IP in X-Forwarded-For (so throttles count visitors, not the
    // frontend server), gets password-reset tokens back instead of an e-mail, and may set user_id on a comment.
    // Leave empty to trust no caller.
    'internal_key' => env('HASHTAGCMS_API_INTERNAL_KEY', ''),
];  