# Configuration Reference

This document lists the configuration keys of `config/hashtagcms.php`, `config/hashtagcmsadmin.php`,
`config/hashtagcmsapi.php` and `config/hashtagcmslog.php`. Every file is merged from the package, so a key you do not
publish keeps its default. `php artisan vendor:publish --tag=hashtagcms.config` copies the first three (plus
`hashtagcmscommon.php`, which only holds the version); copy `hashtagcmslog.php` by hand if you need to change it.

## `config/hashtagcms.php`

### Root Settings
| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `namespace` | string | `HashtagCms\` | The root namespace for the CMS package. |
| `context` | string | `hashtagcms` | The fallback Site Context (`CONTEXT`). A request finds its site by the site's Domain first, then by `domains`, then this. |
| `mail_fallback` | string | `mail` | `HASHTAGCMS_MAIL_FALLBACK`. `mail` sends through PHP's `mail()` when `MAIL_MAILER=smtp` but SMTP is not set up or cannot be reached, and replaces the `log` mailer in production (it would write reset links into the logs). `none` leaves Laravel's mail settings alone. |
| `installer.claim_minutes` | int | `30` | `HTCMS_INSTALLER_CLAIM_MINUTES`. How long the browser installer's claim lasts unused. See [Installation](02-installation.md#step-6-install-from-the-terminal-or-the-browser). |
| `installer.tracking` | bool | `true` | `HASHTAGCMS_INSTALL_TRACKING`. When `false`, the browser installer sends no install events. See [Install tracking](02-installation.md#install-tracking). |
| `fe_resource_version` | string | empty | `FE_RESOURCE_VERSION`. Frontend asset version: replaces `%{version}%` in theme and category header/footer content and is added as `?v=` to CSS, JS and image helpers. Bump it with `php artisan cms:version-bump`. |
| `blog_per_page` | int | `10` | Number of posts per page in blog modules. |
| `more_categories_on_blog_listing` | array | `[]` | Extra category link rewrites listed with the blog (for example `['support']`). |
| `additional_middleware` | array | `[]` | Middleware added to every HashtagCMS frontend route (for example `['auth']`). |
| `custom_module_strict` | bool | `false` | `HASHTAGCMS_CUSTOM_MODULE_STRICT`. When `true`, a Custom module's handler runs only if its class implements `HashtagCms\Core\Contracts\CustomModuleHandler`. When `false` (the 3.1.x default) other classes still run, with a deprecation warning in the log. |
| `lazy_loading.prevent` | bool | `true` | `HASHTAGCMS_PREVENT_LAZY_LOADING`. Lazy-loading guard for HashtagCMS's own models (`HashtagCms\...`); your app's models are never touched. See [Performance](28-performance.md#lazy-loading-guard). |
| `lazy_loading.action` | string | `auto` | `HASHTAGCMS_LAZY_LOADING_ACTION`: `auto` throws in `local` and `testing` and logs a warning anywhere else; `throw` or `log` force one. |
| `externals` | array | *See below* | Configuration for Headless/Microservice API loading. |
| `message` | array | | `zeroModuleSelected` (HTML shown when a category has no module) and `maintenance` (`html`, or a `view` such as `hashtagcms::fe.maintenance`, shown when a site is under maintenance). |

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

Admin uploads use the `media` keys of `config/hashtagcmsadmin.php`, below.

---

### `domains` Array
Maps Domain Names (Host) to Site Contexts, so one install serves many sites and one site can answer on several hosts.
A site's own Domain is tried first; the port and a leading `www.` don't count in either. In external API mode the
map is the only lookup, so every host the frontend serves must be in it.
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
| `enable_external_api` | bool | `false` | Master switch for External API loading (`HASHTAGCMS_ENABLE_EXTERNAL_API`). |
| `session_user_provider` | bool | `true` | `HASHTAGCMS_EXTERNAL_SESSION_USER_PROVIDER`. With the external API on, switches the `web` guard to the session-backed `hashtagcms_external_api` user provider (only when it still uses `eloquent`), so users who signed in through the API stay signed in. |
| `external_api_cache_prefix` | string | `api_` | Cache prefix for public API data. |
| `external_api_base_url` | string | `APP_URL` | Base URL for remote HashtagCMS API. |
| `config_api` | string | URL | Endpoint for site configuration. |
| `data_api` | string | URL | Endpoint for loading page data. |
| `sitemap_api` | string | URL | Endpoint for the sitemap data (`sites/v1/sitemap`), used for `/sitemap.xml` in external API mode. |
| `menus_api` | string | URL | Endpoint for the menus (`sites/v1/menus`), used by `htcms_get_menu()` in external API mode. |
| `login_api` | string | URL | Endpoint for external user login. |
| `logout_api` | string | URL | Endpoint for user logout. |
| `user_me_api` | string | URL | Endpoint for user data. |
| `user_profile_update_api` | string | URL | Endpoint for profile updates. |
| `publish_api` | string | URL | Endpoint for analytics publishing. |
| `contact_api` | string | URL | Endpoint for contact form submissions. |
| `subscribe_api` | string | URL | Endpoint for newsletter subscriptions. |

Each endpoint has its own env var (`HASHTAGCMS_CONFIG_API`, `HASHTAGCMS_DATA_API`, `HASHTAGCMS_LOGIN_API`,
`HASHTAGCMS_LOGOUT_API`, `HASHTAGCMS_USER_ME_API`, `HASHTAGCMS_USER_PROFILE_UPDATE_API`, `HASHTAGCMS_PUBLISH_API`,
`HASHTAGCMS_CONTACT_API`, `HASHTAGCMS_SUBSCRIBE_API`, `HASHTAGCMS_SITEMAP_API`, `HASHTAGCMS_MENUS_API`); left out, it is built from `HASHTAGCMS_EXTERNAL_API_BASE_URL`.
The three numbers are `HASHTAGCMS_EXTERNAL_SERVICE_TIMEOUT`, `HASHTAGCMS_EXTERNAL_CONFIG_CACHE_TTL` and
`HASHTAGCMS_EXTERNAL_DATA_CACHE_TTL`.

---

### `seo` Array
One address per page, hreflang and the sitemap. See [SEO: Canonical URLs, hreflang and the Sitemap](49-seo-canonical-urls-and-sitemap.md).

| Key | Type | Default | Description |
| :--- | :--- | :--- | :--- |
| `redirect_default_prefix` | bool | `true` | 301 `/en/web/x`, `/web/x`, `/hi/x` and a trailing slash to the canonical address (`HASHTAGCMS_REDIRECT_DEFAULT_PREFIX`). GET and HEAD frontend requests only. |
| `hreflang` | bool | `true` | hreflang + x-default links in the page head, load-data `meta.alternates` and the sitemap (`HASHTAGCMS_HREFLANG`). |
| `sitemap` | bool | `true` | Serve `/sitemap.xml` (`HASHTAGCMS_SITEMAP`). |
| `sitemap_cache_ttl` | int | `60` | Minutes the frontend keeps the sitemap data; `0` builds it on every request (`HASHTAGCMS_SITEMAP_CACHE_TTL`). |

The site prop `canonical_base` (for example `https://www.example.com`) fixes the base of every canonical URL.

### `service_urls` Array
Service modules (a module's `data_handler` URL) are called by the server, so these calls are checked first, and so is
every redirect. Cloud metadata and link-local addresses (`169.254.0.0/16`, `fe80::/10`) are always refused.

| Key | Env var | Default | Description |
| :--- | :--- | :--- | :--- |
| `allowed_hosts` | `HASHTAGCMS_SERVICE_ALLOWED_HOSTS` | empty (any host) | Comma-separated hosts Service modules may call; `*.example.com` also allows subdomains. |
| `block_private` | `HASHTAGCMS_SERVICE_BLOCK_PRIVATE` | `false` | Also refuse loopback and private networks (`127/8`, `10/8`, `172.16/12`, `192.168/16`, `::1`, `fc00::/7`). |

---

### Cache keys
| Key | Env var | Default | Description |
| :--- | :--- | :--- | :--- |
| `enable_cache` | `HASHTAGCMS_ENABLE_CACHE` | `true` | Master switch for the frontend's cache: the site config, and pages and configs read from an external API. |
| `cache_namespace` | `HASHTAGCMS_CACHE_NAMESPACE` | `APP_NAME` | Prefix that keeps this project's keys apart on a shared Redis: keys become `{namespace}:{type}:{key}`. |
| `internal_cache_prefix` | `HASHTAGCMS_INTERNAL_CACHE_PREFIX` | `cms_` | Prefix of internal keys. |
| `database_cache_prefix` | `HASHTAGCMS_DATABASE_CACHE_PREFIX` | `db_` | Prefix of keys for data read from the local database (the site config). |
| `external_source_cache_prefix` | `HASHTAGCMS_EXTERNAL_SOURCE_CACHE_PREFIX` | `ex_` | Prefix of keys for data read from another HashtagCMS's API (external API mode). |
| `cache_site_config_ttl` | `HASHTAGCMS_CACHE_SITE_CONFIG_TTL` | `30` | Minutes the site config is kept. `?clear_cache=true` purges it in debug mode or for a signed-in staff user. |

See [Caching](38-caching.md).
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
| `theme` | `hashtagcms::be.modern` | Admin panel theme (the theme picked in the session, `modern` by default). |
| `theme_assets` | `assets/hashtagcms/be/modern` | Public folder of the theme's assets. |
| `resource_dir` | `be/modern` | Resource directory relative to assets. |
| `base_path` | `HASHTAGCMS_ADMIN_BASE_PATH`, default `/admin` | Where the admin panel lives, e.g. `HASHTAGCMS_ADMIN_BASE_PATH=/cms-admin`. Routes, links, the sign-in page and the guest redirect all follow it; `/admin` then answers 404. Run `php artisan config:clear` after changing it. |
| `version` | `BE_RESOURCE_VERSION` | Admin asset version added as `?v=`. Bump it with `php artisan cms:version-bump --be`. |
| `left_menu_width` | `HASHTAGCMS_ADMIN_LEFT_MENU_WIDTH`, default 200px | Since 3.1.6. Width of the open left menu, in pixels (`280`) or as a CSS length (`18rem`). If you have published this config file, add the key to it. |
| `app_url` | `ADMIN_APP_URL`, else `APP_URL` | The admin's own address, when it differs from the site's. |
| `media_path` | `/storage/media` | Public path of admin uploads. |
| `records_per_page` | `20` | Rows per page in admin lists. |
| `show_delete_popup` | `true` | Ask before a delete. |
| `show_download_button` | `true` | Show the CSV download button on lists (still needs the Download right). |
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
| `upload_path` | string | `media` | Folder admin uploads go to, on the media disk (so `storage/app/public/media` with the `public` disk). |
| `disk` | string | empty | `HASHTAGCMS_MEDIA_DISK`. The disk uploads are saved on. Empty means the app's default disk, except that Laravel's private `local` disk becomes `public`, because uploads are served from `/storage/media`. Set it to `s3` or another disk to keep uploads elsewhere. |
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
| `login_session` | string | `+ 1 year` | How long an API token lasts. |
| `api_cache_enabled` | bool | `true` | Enables response caching for public API endpoints, on the app's cache store (`HASHTAGCMS_API_CACHE_ENABLED`). |
| `cache_load_data_ttl` | int | `14400` | TTL (seconds) for `sites/v1/load-data` cache (`HASHTAGCMS_CACHE_LOAD_DATA_TTL`). |
| `cache_load_data_mobile_ttl` | int | `14400` | TTL (seconds) for `sites/v1/load-data-mobile` cache (`HASHTAGCMS_CACHE_LOAD_DATA_MOBILE_TTL`). |
| `cache_load_config_ttl` | int | `14400` | TTL (seconds) for `configs/v1/site-configs` cache (`HASHTAGCMS_CACHE_LOAD_CONFIG_TTL`). |
| `cache_sitemap_ttl` | int | `3600` | TTL (seconds) for `sites/v1/sitemap` cache (`HASHTAGCMS_CACHE_SITEMAP_TTL`). |
| `cache_menus_ttl` | int | `3600` | TTL (seconds) for `sites/v1/menus` cache; a change in Menu Manager clears it (`HASHTAGCMS_CACHE_MENUS_TTL`). |
| `cache_header_include` | array | `x-api-secret`, `x-site`, `x-lang`, `x-platform`, `x-category`, `x-microsite` | Request headers that are part of the API cache key (`HASHTAGCMS_CACHE_HEADER_INCLUDE`). |
| `throttle_login` | string | `throttle:10,1` | Rate limit for `public/user/v1/login`. |
| `throttle_register` | string | `throttle:5,1` | Rate limit for `public/user/v1/register`. |
| `throttle_profile` | string | `throttle:5,1` | Rate limit for `user/v1/profile`. |
| `throttle_contact` | string | `throttle:2,1` | Rate limit for `public/common/v1/contact`. |
| `throttle_subscribe` | string | `throttle:2,1` | Rate limit for `public/common/v1/newsletter` (and its old aliases). |
| `throttle_analytics` | string | `throttle:100,1` | Rate limit for `public/kpi/v1/publish`. |
| `throttle_admin` | string | `throttle:60,1` | Rate limit for `private/cache/v1/*` admin endpoints. |
| `throttle_comment` | string | `throttle:5,1` | Rate limit for `public/common/v1/comment`. |
| `throttle_password` | string | `throttle:5,1` | Rate limit for `public/user/v1/password/forgot` and `password/reset`. |
| `internal_key` | string | *(empty)* | Shared secret for a trusted frontend (`HASHTAGCMS_API_INTERNAL_KEY`), sent as `X-Htcms-Internal-Key`. With it the public routes believe `X-Forwarded-For` (throttles count visitors), `password/forgot` returns the token instead of mailing it, and a comment may carry `user_id`. Empty trusts no caller. |

Each throttle rule has its own counter, so one form never uses up another's limit. The API answers `429` over the
limit.

---

## `config/hashtagcmslog.php`

External log export. Every key has an env var; see [External Log Export](45-log-export.md).

| Key | Env var | Default |
| :--- | :--- | :--- |
| `enabled` | `CMS_LOG_EXPORT_ENABLED` | `false` |
| `driver` | `CMS_LOG_EXPORT_DRIVER` | `none` (`graylog`, `last9`) |
| `min_level` | `CMS_LOG_EXPORT_MIN_LEVEL` | `error` |
| `async` | `CMS_LOG_EXPORT_ASYNC` | `true` |
| `queue` | `CMS_LOG_EXPORT_QUEUE` | `default` |
| `graylog.host`, `port`, `protocol` | `GRAYLOG_HOST`, `GRAYLOG_PORT`, `GRAYLOG_PROTOCOL` | none, `12201`, `tcp` |
| `last9.endpoint`, `auth_header`, `auth_value`, `timeout` | `LAST9_OTLP_ENDPOINT`, `LAST9_AUTH_HEADER`, `LAST9_AUTH_VALUE`, `LAST9_TIMEOUT` | none, `Authorization`, none, `2` |
| `redact_keys` | | `password`, `token`, `secret`, and more |
