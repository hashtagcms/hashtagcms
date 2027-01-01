# Configuration

Configuration files are located in `config/`. Every key is listed, with its env var and default, in the
[Configuration Reference](32-config-reference.md).

## `hashtagcms.php`
The main configuration file.
-   `namespace`: The root namespace of the package.
-   `context`: The default site context (e.g., `hashtagcms`).
-   `info`: Site metadata (view folder, theme, base path).
    -   `assets_path`: Base URL and path for frontend assets (`js`, `css`, `img`).
-   `media`: Upload paths and drivers.
-   `domains`: Mapping of domains to contexts.
-   `redirect_with_message_design`: CSS classes for success/error flash messages.
-   `externals`: External API mode (a frontend that reads another HashtagCMS's API), its endpoints and
    `external_service_timeout`.
-   `additional_middleware`: Global middleware for all Frontend routes.
-   `installer.claim_minutes`: How long the browser installer's claim lasts unused.
-   `installer.tracking`: Whether the browser installer counts the install (`HASHTAGCMS_INSTALL_TRACKING`).
-   `mail_fallback`: E-mail when SMTP is not set up.
-   `fe_resource_version`: Frontend asset version (`?v=`).
-   `custom_module_strict`: Custom module handlers must implement `CustomModuleHandler`.
-   `lazy_loading`: The lazy-loading guard for HashtagCMS models.
-   `enable_cache`, `cache_namespace`, `cache_site_config_ttl` and the cache prefixes.

## `hashtagcmsadmin.php`
Controls the Backend behavior.
-   `cmsInfo`:
    -   `theme`: The active Admin Theme (`hashtagcms::be.modern`).
    -   `version`: Admin asset version (`BE_RESOURCE_VERSION`).
    -   `resource_dir`: Path to admin views.
    -   `module_types`: ~~Allowed types (`Static`, `Query`, `Service`, etc.)~~ — **Moved to database.** Manage via Admin → Settings → Module Types.
-   `media`: The upload disk (`HASHTAGCMS_MEDIA_DISK`), folder and allowed file types.
-   `permissions`: Permission cache and `readonly_actions`.
-   `imageSupportedByBrowsers`: List of allowed image extensions.
-   `chartPages`: Pagination limits for charts.
-   `json_query_in_query_module`: Enable/Disable JSON syntax for Query Modules.

## `hashtagcmsapi.php`
API specific settings.
-   `route_prefix`: The API prefix (`api/hashtagcms`, `HASHTAGCMS_API_PREFIX`).
-   `login_session`: Token validity duration (e.g., `+ 1 year`).
-   `login_session_expiry_format`: Date format for expiry.
-   `api_cache_enabled` and the `cache_*_ttl` keys: API response caching.
-   `throttle_*`: Rate limits of the public forms and sign-in.
-   `internal_key`: Shared secret for a trusted frontend.

## `hashtagcmslog.php`
External log export (Graylog, Last9). See [External Log Export](45-log-export.md).

## `hashtagcmscommon.php`
Shared settings.
-   `version`: Current CMS version.

## Environment Variables (.env)
Crucial variables:
```ini
CONTEXT=hashtagcms                     # the site served when the domain is not mapped to one
HASHTAGCMS_API_INTERNAL_KEY=           # optional: shared secret for a trusted frontend (see docs/32)
HASHTAGCMS_MEDIA_DISK=                 # optional: upload disk; empty means public
HASHTAGCMS_PREVENT_LAZY_LOADING=true   # N+1 guard for HashtagCMS models
HASHTAGCMS_LAZY_LOADING_ACTION=auto    # auto | throw | log
HTCMS_INSTALLER_CLAIM_MINUTES=30       # browser installer claim
HASHTAGCMS_INSTALL_TRACKING=true       # false: the browser installer sends no install events
FE_RESOURCE_VERSION=                   # set by php artisan cms:version-bump
BE_RESOURCE_VERSION=
```
