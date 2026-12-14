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
Protects all `/install*` routes. "Installed" is decided by `HashtagCms\Core\Installer\InstallState`:
`site_props.site_installed = 1`, or, when that row is missing on a database that already has a site, the installer's
marker file (`storage/app/hashtagcms-installed`, written on every finished install) or an admin (user 1) who is no
longer the seeded placeholder. So deleting the `site_installed` prop never reopens the installer, and system props
such as `site_installed` cannot be deleted in the admin.
- Allows installer steps only while the CMS is not installed.
- Automatically switches `SESSION_DRIVER=database` to `file` during installation so CSRF works before `sessions` is migrated.
- Once installed, redirects `GET /install` to `/` and returns `403 Forbidden` for all other installer endpoints (`/install/status`, `/install/migrate`, `/install/seed`, `/install/publish`, `/install/save`).

### `EnsureInstallClaim`
Runs after `EnsureNotInstalled` on the installer routes (not on `/install/installer.js`), so only the browser that opened the installer first can finish it:
- The first `GET /install` takes the claim (`HashtagCms\Core\Installer\InstallClaim`) and sets the `htcms_install_claim` cookie (HttpOnly, SameSite strict). Only a hash of it is stored, in `storage/app/hashtagcms-install.claim`.
- Other browsers get an "Installation in progress" page (423) on `GET /install`, and `403` with `error: IN_PROGRESS` on the other installer endpoints.
- A claim unused for `hashtagcms.installer.claim_minutes` (30) lapses; `php artisan cms:install-unlock` removes it; a successful save releases it.

### `EnsureAdminApiAccess`
Protects private API routes (such as `/api/hashtagcms/private/cache/v1/*`) in addition to `auth:sanctum`:
- Rejects `Visitor` tokens and non-admin users with `403 Forbidden`.
- The cache routes (since 3.1.5) use it as `EnsureAdminApiAccess::class.':clear-cache'`: a Staff user who is not an admin gets
  through when one of their roles has the `clear-cache` permission (Roles Rights in the admin). No role has it by
  default.

### `SingleValueParams` and `TrustInternalForwardedFor`
Run on the public API. `SingleValueParams` answers `400` JSON when a parameter such as `site` or `lang` is sent as an
array. `TrustInternalForwardedFor` believes `X-Forwarded-For` only from a caller that sends the internal key (below).

### `Etag` (`etag`)
Provides HTTP `ETag` / `304 Not Modified` support for `GET`/`HEAD` responses (`HashtagCms\Core\Middleware\Api\Etag`).
It is registered as the `etag` alias but not applied to the HashtagCMS routes; add it to your own routes, or to
`additional_middleware` in `config/hashtagcms.php`, if you want it.

---

## Admin Routing & CRUD Hardening
- The dynamic admin route dispatcher only invokes `public`, non-static, non-magic controller methods and blocks inherited framework `Controller` methods (`middleware`, `validate`, `authorize`, etc.).
- Internal database and file helpers (`rawInsert`, `rawDelete`, `rawUpdate`, `bulkUpdateIndex`, `bulkRawUpdate`, `upload`) are `protected` and cannot be invoked over HTTP.
- `AdminBaseModel::searchData()` allowlists search operators, validates columns and relations against database schema metadata, and enforces Contributor ownership filters on relational searches.

## API Authentication & Rate Limiting
- **Token Revocation**: `POST /api/hashtagcms/user/v1/logout` revokes the caller's current Sanctum access token.
- **Rate Limiting**: Configurable via `config/hashtagcmsapi.php` (`throttle_login`, `throttle_register`, `throttle_profile`, `throttle_contact`, `throttle_comment`, `throttle_password`, `throttle_analytics`, `throttle_admin`). A trusted frontend that sends `HASHTAGCMS_API_INTERNAL_KEY` as `X-Htcms-Internal-Key` has its `X-Forwarded-For` believed, so the throttles count its visitors; nobody else's is.

## Passwords and sign-out
- **Neutral reset answers**: the frontend reset form and `POST /api/hashtagcms/public/user/v1/password/forgot` give
  the same answer for every e-mail, and a reset with an unknown e-mail gets the bad-token answer, so neither shows
  which e-mails are registered. Only a caller with the internal key is told.
- A password reset revokes the user's API tokens and signs out their other sessions.
- **Logout is POST only** (`POST /logout`). `GET /logout` shows a sign-out button, so a link or an image on another
  site cannot sign anyone out.

## Admin changes need POST
Admin actions that change data (save, delete, publish, approve, sort, cache clearing, `translateNow`,
`category/insertCategory` and the like) accept `POST` only. A refused write answers `403`.

## Uploads
Admin uploads accept only image, video, audio, PDF and office files (no SVG), by extension, and are stored under a
random name. Change the list with `HASHTAGCMS_UPLOAD_ALLOWED_EXTENSIONS`; see [Media](12-media.md).

## Sites
A user granted some sites can manage only those: site settings, cloning, categories and the site list answer `403`
for any other site. A super-admin has every site.

## CSRF
Standard Laravel CSRF protection is active for Web and Installer routes.
- **API Requests**: Use stateless Sanctum Bearer tokens (`Authorization: Bearer <token>`), bypassing CSRF.

## XSS & Sanitization
The helper `sanitize()` is available to clean user input (removes `script` tags). Contact, comment and newsletter
values from the public forms and the API are stored as plain text (tags and script blocks removed).
Rich Text content (WYSIWYG) is stored as raw HTML, so outputting it requires `{!! $content !!}` — ensure you trust your content editors.
