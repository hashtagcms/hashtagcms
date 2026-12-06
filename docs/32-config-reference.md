# Configuration Reference

This document provides a comprehensive reference for all configuration keys found in `config/hashtagcms.php` and `config/hashtagcmsadmin.php`.

## `config/hashtagcms.php`

### Root Settings
| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `namespace` | string | `HashtagCms\` | The root namespace for the CMS package. |
| `context` | string | `hashtagcms` | The default Site Context (e.g., `web`, `app`). Used when domain mapping fails. |
| `blog_per_page` | int | `10` | Number of posts per page in blog modules. |
| `externals` | array | *See below* | Configuration for Headless/Microservice API loading. |

---

### `info` Array
General site information.

| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `site_name` | string | `Hashtag CMS` | Visual name of the site. |
| `view_folder` | string | `hashtagcms::fe` | Root namespace/folder for frontend views. |
| `theme` | string | `fe.default` | Active frontend theme directory. |
| `base_path` | string | `''` | Base path suffix (rarely used). |
| `records_per_page` | int | `20` | Default pagination limit for lists. |
| `media_path` | string | `/storage/media` | Public path for media files. |
| `assets_path` | array | *See below* | Asset configurations. |

**`info.assets_path` Structure:**
```php
'assets_path' => [
    'base_url' => env('ASSET_URL', ''), // CDN URL
    'base_path' => '/assets/hashtagcms/fe', // Local path suffix
    'js' => 'js', // JS folder name
    'css' => 'css', // CSS folder name
    'image' => 'img' // Image folder name
]
```

---

### `media` Array
File upload handling.

| Key | Type | Description |
| :--- | :--- | :--- |
| `upload_path` | string | Physical path (relative to `storage/app`). Default: `public/media`. |
| `http_path` | string | Public URL path. Default: `/storage/media`. |

---

### `domains` Array
Maps Domain Names (Host) to Site Contexts.
```php
'domains' => [
    'localhost' => 'hashtagcms',
    'example.com' => 'web',
    'api.example.com' => 'api_context'
]
```

---

### `externals` Array
Configuration for Headless mode and External API loading.

| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `enable_external_api` | bool | `false` | Master switch for External API loading. |
| `external_api_cache_prefix` | string | `api_` | Cache prefix for public API data. |
| `external_api_base_url` | string | `APP_URL` | Base URL for remote HashtagCMS API. |
| `config_api` | string | URL | Endpoint for site configuration. |
| `data_api` | string | URL | Endpoint for loading page data. |
| `login_api` | string | URL | Endpoint for external user login. |
| `logout_api` | string | URL | Endpoint for user logout. |
| `user_me_api` | string | URL | Endpoint for user data. |
| `user_profile_update_api` | string | URL | Endpoint for profile updates. |
| `publish_api` | string | URL | Endpoint for analytics publishing. |
| `contact_api` | string | URL | Endpoint for contact form submissions. |
| `subscribe_api` | string | URL | Endpoint for newsletter subscriptions. |
| `external_service_timeout` | int | `5` | Timeout (seconds) for external service calls. |
| `external_config_cache_ttl` | int | `60` | Config cache duration (minutes). |
| `external_data_cache_ttl` | int | `30` | Data cache duration (minutes). |

---

### `redirect_with_message_design` Array
CSS classes for controller redirects (`withMessage`).
-   `css_success`: e.g. `alert alert-primary mb-0 appear`
-   `css_error`: e.g. `alert-danger alert mb-0 appear`
-   `css_error_close_button`: Icon class (e.g. `fa fa-times`)

---

## `config/hashtagcmsadmin.php`

### `cmsInfo` Array
Backend configuration.

| Key | Value | Description |
| :--- | :--- | :--- |
| `theme` | `hashtagcms::be.neo` | Admin panel theme. |
| `resource_dir` | `be/neo` | Resource directory relative to assets. |
| `base_context` | `admin` | Helper context. |
| `base_path` | `/admin` | URL prefix for admin routes. |
| `module_types` | ~~`['Static', 'Query', ...]`~~ | **Removed from config.** Module types are now managed via Admin → Settings → Module Types in the database. |
| `action_as_ajax` | `['delete', ...]` | Actions that trigger AJAX instead of Page Load. |
| `debug_logging` | `false` | Enable verbose request/permission logging. Set `CMS_DEBUG_LOGGING=true` in `.env` to activate. |

### Other Keys
| Key | Type | Description |
| :--- | :--- | :--- |
| `chartPages` | int | Pagination limit for chart data. |
| `imageSupportedByBrowsers` | array | List of valid image extensions (e.g. `jpg`, `webp`). |
| `json_query_in_query_module` | bool | If `true`, allows JSON syntax in Query Module definitions. |

### `media` Array (admin)
| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `upload_path` | string | `media` | Folder admin uploads go to, on the default disk. |
| `allowed_extensions` | string or array | empty (the built-in list) | File types an admin upload may have, comma-separated (`HASHTAGCMS_UPLOAD_ALLOWED_EXTENSIONS`). Any other type is refused. See [Media](12-media.md#allowed-file-types). |

### `permissions` Array
| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `module_cache_ttl` | int | `86400` | How long the URL-to-module mapping is cached (seconds). |
| `cache_key_prefix` | string | `cms_permissions_` | Session key prefix of the cached module grants. |
| `cache_ttl` | int | `0` | Permission cache TTL (seconds); `0` turns it off. |
| `readonly_actions` | array | `['read', 'download']` | Actions a read-only module grant still allows; every other action is refused. See [Adding Your Own Permission](47-adding-your-own-permission.md). |

---

## `config/hashtagcmsapi.php`

| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `route_prefix` | string | `api/hashtagcms` | Base prefix for all HashtagCMS API routes (`HASHTAGCMS_API_PREFIX`). |
| `api_cache_enabled` | bool | `true` | Enables Redis response caching for public API endpoints (`HASHTAGCMS_API_CACHE_ENABLED`). |
| `cache_load_data_ttl` | int | `14400` | TTL (seconds) for `sites/v1/load-data` cache. |
| `cache_load_data_mobile_ttl` | int | `14400` | TTL (seconds) for `sites/v1/load-data-mobile` cache. |
| `cache_load_config_ttl` | int | `14400` | TTL (seconds) for `configs/v1/site-configs` cache. |
| `throttle_login` | string | `throttle:10,1` | Rate limit for `public/user/v1/login`. |
| `throttle_register` | string | `throttle:5,1` | Rate limit for `public/user/v1/register`. |
| `throttle_profile` | string | `throttle:5,1` | Rate limit for `user/v1/profile`. |
| `throttle_contact` | string | `throttle:2,1` | Rate limit for `public/common/v1/contact`. |
| `throttle_analytics` | string | `throttle:100,1` | Rate limit for `public/kpi/v1/publish`. |
| `throttle_admin` | string | `throttle:60,1` | Rate limit for `private/cache/v1/*` admin endpoints. |
| `throttle_comment` | string | `throttle:5,1` | Rate limit for `public/common/v1/comment`. |
| `throttle_password` | string | `throttle:5,1` | Rate limit for `public/user/v1/password/forgot` and `password/reset`. |
| `internal_key` | string | *(empty)* | Shared secret for a trusted frontend (`HASHTAGCMS_API_INTERNAL_KEY`), sent as `X-Htcms-Internal-Key`. With it the public routes believe `X-Forwarded-For` (throttles count visitors), `password/forgot` returns the token instead of mailing it, and a comment may carry `user_id`. Empty trusts no caller. |
