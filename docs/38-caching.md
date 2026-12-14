# Caching in HashtagCMS

HashtagCMS includes a caching layer (any Laravel cache store; Redis recommended) to ensure high performance and low latency for API responses. This document outlines how caching works, how to configure it, and how to manage the cache via API.

## Overview

The system uses a **Cache-Aside** pattern where API responses for content (Site Configs, Page Data, Blog Lists) are cached in the app's cache store. Subsequent requests with the same parameters and headers are served directly from the cache.

The caching system is implemented via the `RedisCacheManager` class and integrated directly into the `ServiceController`.

## Configuration

### Cache Headers
Dynamic caching keys can include specific request headers. This is configured in `config/hashtagcmsapi.php`.

```php
// config/hashtagcmsapi.php
return [
    // ...
    'cache_header_include' => ['x-api-secret', 'x-site', 'x-lang', 'x-platform', 'x-category', 'x-microsite'],
];
```

Any header defined in this array will be appended to the cache key if present in the request. This allows you to cache different versions of content based on user context (e.g., different API keys or microsites).

## Cache Keys implementation

Cache keys are automatically generated using the following pattern:

```
{prefix}_{context}_{lang}_{platform}_{category}_{microsite}_{header_value_1}_{header_value_2}...
```

*   **Prefix**: E.g., `load_data`, `site_configs`, `blog_latests`
*   **Context**: Site identifier (e.g., `web`, `ios`)
*   **Standard Params**: Language and Platform
*   **Headers**: Values of headers specified in `cache_header_include`

## API Endpoints (Cached)

The following public API endpoints are automatically cached:

*   `GET /api/hashtagcms/public/configs/v1/site-configs`
*   `GET /api/hashtagcms/public/sites/v1/load-data`
*   `GET /api/hashtagcms/public/sites/v1/load-data-mobile`
*   `GET /api/hashtagcms/public/sites/v1/blog/latests`

**TTL (Time To Live)**: site-configs, load-data and load-data-mobile keep an answer for 4 hours (14400 seconds:
`cache_load_config_ttl`, `cache_load_data_ttl` and `cache_load_data_mobile_ttl` in `config/hashtagcmsapi.php`, or the
`HASHTAGCMS_CACHE_LOAD_*_TTL` env vars); blog/latests for 300 seconds. Saving in the admin clears what changed.
`HASHTAGCMS_API_CACHE_ENABLED=false` turns the API cache off.

The frontend has its own cache switch, `HASHTAGCMS_ENABLE_CACHE` (the site config, and pages and configs read from an
external API),
and the site config is kept for `HASHTAGCMS_CACHE_SITE_CONFIG_TTL` minutes (30). `?clear_cache=true` on a page purges
it, in debug mode or for a signed-in staff user. All the keys are in the
[Configuration Reference](32-config-reference.md#cache-keys).

## Cache Management API

HashtagCMS provides specific endpoints to manage the cache programmatically via the `CacheController`.

> **Note**: All cache management endpoints are **protected** by `auth:sanctum` and `EnsureAdminApiAccess`. Only an admin, or a Staff user whose role has the `clear-cache` permission (since 3.1.5; no role has it by default, tick it in Roles rights) can use them; everyone else, `Visitor` tokens included, receives `403 Forbidden`. The `clear-*` endpoints accept `POST` only (a `GET` could be fired by an image tag or a link preview).

### Authentication
**Sanctum Token (admin, or Staff with `clear-cache`)**
*   `Authorization: Bearer <access-token>`

**Context Validation**
*   `x-site` (or `site` param): Valid site context key (alphanumeric, `.`, `_`, `-`; wildcards are rejected).

### 1. List Cache Keys
Get a list of all keys currently in the Redis cache.

*   **Endpoint:** `GET /api/hashtagcms/private/cache/v1/keys`
*   **Headers:**
    *   `Authorization`: Bearer `<token>`
*   **Parameters:**
    *   `pattern` (optional): Redis key pattern (default: `*`)
*   **Response:**
    ```json
    {
        "success": true,
        "count": 5,
        "data": [
            "hashtagcms_database_load_data_web_en_web_...",
            "hashtagcms_database_site_configs_web_en_web_..."
        ]
    }
    ```

### 2. Clear Site Config
*   **Endpoint:** `POST /api/hashtagcms/private/cache/v1/clear-site-config`
*   **Headers:** `Authorization`, `x-site`
*   **Response:** `{"success": true, "message": "Cleared N site config entries for site '...'", "keys_cleared": N}`

### 3. Clear Load Data
*   **Endpoint:** `POST /api/hashtagcms/private/cache/v1/clear-load-data`
*   **Headers:** `Authorization`, `x-site`
*   **Response:** `{"success": true, "message": "Cleared N load data entries for site '...'", "keys_cleared": N}`

### 4. Clear All Cache
Flush all cache entries. Use with caution.

*   **Endpoint:** `POST /api/hashtagcms/private/cache/v1/clear-all`
*   **Headers:** `Authorization`
*   **Response:**
    ```json
    {
        "message": "Cache cleared successfully",
        "status": 200
    }
    ```

### 5. Clear Specific Key
Remove a single item from the cache.

*   **Endpoint:** `POST /api/hashtagcms/private/cache/v1/clear-key`
*   **Headers:** `Authorization`
*   **Parameters:**
    *   `key`: The exact cache key to remove
*   **Response:**
    ```json
    {
        "message": "Cache key '...' cleared successfully",
        "status": 200
    }
    ```

## Requirements

*   **Any cache store** works for caching. Listing keys (`keys`) and clearing by site (`clear-site-config`,
    `clear-load-data`) need **Redis**; on another store they find nothing, and `clear-all` flushes the whole store.
    ```env
    CACHE_STORE=redis
    REDIS_HOST=127.0.0.1
    REDIS_PASSWORD=null
    REDIS_PORT=6379
    ```
