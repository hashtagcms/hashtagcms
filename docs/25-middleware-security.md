# Middleware & Security

## Core Middleware
HashtagCMS ships with core middleware under `src/Core/Middleware`.

### `FeMiddleware` (`interceptor`)
Processes incoming frontend requests through the `ContextPipeline`:
1. Detects the current **Site** from domain/context (`SiteConfigResolver`).
2. Detects **Language** from URL/config (`LanguageResolver`).
3. Detects **Platform** from URL/config (`PlatformResolver`).
4. Resolves the **Category / Route** callable (`RouteResolver`).

### `BeMiddleware` (`cmsInterceptor`)
Protects all Admin Panel routes:
- Requires an authenticated `Staff` user (`Visitor` users receive `403`).
- Ensures the user has access to at least one site and defaults to an accessible site ID.
- Bounds `records_per_page` session preferences (`1`–`200`).

### `CmsModuleInfo` (`cmsModuleInfo`)
Resolves the current Admin module from the URL and enforces early RBAC rejection:
- Rejects non-admin users who lack module permissions with `403`.
- Fails closed (`403`) for non-admin requests targeting unregistered admin controllers (except explicitly permitted utility controllers like `ajax` and `dashboard`, which enforce their own checks).

### `EnsureNotInstalled`
Protects all `/install*` routes using the database flag `site_props.site_installed`:
- Allows installer steps only when tables do not exist yet or `site_installed != 1`.
- Automatically switches `SESSION_DRIVER=database` to `file` during installation so CSRF works before `sessions` is migrated.
- Once `site_installed = 1`, redirects `GET /install` to `/` and returns `403 Forbidden` for all other installer endpoints (`/install/status`, `/install/migrate`, `/install/seed`, `/install/publish`, `/install/save`).

### `EnsureInstallClaim`
Runs after `EnsureNotInstalled` on the installer routes (not on `/install/installer.js`), so only the browser that opened the installer first can finish it:
- The first `GET /install` takes the claim (`HashtagCms\Core\Installer\InstallClaim`) and sets the `htcms_install_claim` cookie (HttpOnly, SameSite strict). Only a hash of it is stored, in `storage/app/hashtagcms-install.claim`.
- Other browsers get an "Installation in progress" page (423) on `GET /install`, and `403` with `error: IN_PROGRESS` on the other installer endpoints.
- A claim unused for `hashtagcms.installer.claim_minutes` (30) lapses; `php artisan cms:install-unlock` removes it; a successful save releases it.

### `EnsureAdminApiAccess`
Protects private API routes (such as `/api/hashtagcms/private/cache/v1/*`) in addition to `auth:sanctum`:
- Rejects `Visitor` tokens and non-admin users with `403 Forbidden`.

### `Etag` (`etag`)
Provides HTTP `ETag` / `304 Not Modified` support for `GET`/`HEAD` API responses (`HashtagCms\Core\Middleware\Api\Etag`).

---

## Admin Routing & CRUD Hardening
- The dynamic admin route dispatcher only invokes `public`, non-static, non-magic controller methods and blocks inherited framework `Controller` methods (`middleware`, `validate`, `authorize`, etc.).
- Internal database and file helpers (`rawInsert`, `rawDelete`, `rawUpdate`, `bulkUpdateIndex`, `bulkRawUpdate`, `upload`) are `protected` and cannot be invoked over HTTP.
- `AdminBaseModel::searchData()` allowlists search operators, validates columns and relations against database schema metadata, and enforces Contributor ownership filters on relational searches.

## API Authentication & Rate Limiting
- **Token Revocation**: `POST /api/hashtagcms/user/v1/logout` revokes the caller's current Sanctum access token.
- **Rate Limiting**: Configurable via `config/hashtagcmsapi.php` (`throttle_login`, `throttle_register`, `throttle_profile`, `throttle_contact`, `throttle_comment`, `throttle_password`, `throttle_analytics`, `throttle_admin`). A trusted frontend that sends `HASHTAGCMS_API_INTERNAL_KEY` as `X-Htcms-Internal-Key` has its `X-Forwarded-For` believed, so the throttles count its visitors; nobody else's is.

## CSRF
Standard Laravel CSRF protection is active for Web and Installer routes.
- **API Requests**: Use stateless Sanctum Bearer tokens (`Authorization: Bearer <token>`), bypassing CSRF.

## XSS & Sanitization
The helper `sanitize()` is available to clean user input (removes `script` tags).
Rich Text content (WYSIWYG) is stored as raw HTML, so outputting it requires `{!! $content !!}` — ensure you trust your content editors.
