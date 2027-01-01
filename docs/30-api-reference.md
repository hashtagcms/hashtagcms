# API Reference

HashtagCMS provides a robust REST API for Headless implementations (React, Vue, Mobile Apps).

## Overview
-   **Base URL**: `https://your-domain.com`
-   **Authentication**:
    -   **Public APIs**: No authentication required.
    -   **User APIs**: Require Bearer Token (Sanctum).
    -   **Private APIs** (`/private/...`): Bearer Token of a staff user.
-   **Prefix**: `api/hashtagcms`, set by `HASHTAGCMS_API_PREFIX`.
-   **Errors**: JSON `{"message": "...", "status": 4xx}`. A path under the prefix that does not exist answers JSON `404`,
    or `405` when it exists for another method.

### Common Headers
Most public endpoints accept these context headers (or query params):
-   `x-site` (or `site`): Site Context (e.g., `web`).
-   `x-lang` (or `lang`): Language Code (e.g., `en`).
-   `x-platform` (or `platform`): Platform Key (e.g., `web`).
-   `x-category` (or `category`): Category link rewrite or id (load-data only).

Each of these must be a single value: `?site[]=a` answers `400`.

---

## Public Content

### `GET /api/hashtagcms/public/sites/v1/load-data`
Fetches the complete content structure for a specific category/page.

**Parameters**:
-   `site`, `lang`, `platform`: (Required) see Common Headers.
-   `category`: (Required) Category link rewrite or ID; may include the page (`blog/hello-world`).
-   `microsite`: (Optional) Microsite ID.

A missing value answers `400` (`Lang is missing` and so on); an unknown one `404`.

**Response**:
```json
{
    "status": 200,
    "isLoginRequired": false,
    "isContentFound": true,
    "totalModules": 4,
    "html": "<!DOCTYPE html>...",
    "meta": {
        "site": {...}, "platform": {...}, "lang": {...}, "category": {...}, "page": {...},
        "theme": { "hooks": [ { "alias": "HOOK_HEADER", "modules": [...] } ] },
        "props": [...],
        "canonicalUrl": "https://www.example.com/example",
        "alternates": [ { "lang": "en", "href": "https://www.example.com/example" }, { "lang": "x-default", "href": "..." } ]
    }
}
```

`meta.canonicalUrl` is the page's one address (the default language and platform left out), and `meta.alternates` its
hreflang links (empty with one language, or when the page has its own Meta Canonical). See
[SEO: Canonical URLs, hreflang and the Sitemap](49-seo-canonical-urls-and-sitemap.md).

### `GET /api/hashtagcms/public/sites/v1/sitemap`
What the site's `/sitemap.xml` lists, as data. **Parameters**: `site` (or `x-site`). `400` without it, `404` for an
unknown site. Cached for `cache_sitemap_ttl` seconds.

```json
{
    "domain": "www.example.com", "canonicalBase": null,
    "defaultLang": "en", "defaultPlatform": "web", "defaultCategory": "/",
    "langs": ["en", "hi"], "platforms": ["web"],
    "urls": [ { "platform": "web", "path": "blog/hello-world", "langs": ["en", "hi"], "lastmod": "2026-12-09" } ]
}
```

### `GET /api/hashtagcms/public/sites/v1/menus`
Since 3.1.6. The site's published menus from [Menu Manager](51-menu-manager.md), by name.

**Parameters**:
-   `site`: (Required) see Common Headers.
-   `lang`, `platform`: (Optional) the site's defaults when left out.
-   `group`: (Optional) only this menu, such as `header`. A menu that does not exist is an empty list.
-   `page`: (Optional) only the top-level items for this page and those for every page.

`400` without a site, `404` for an unknown site, language or platform. Cached for `cache_menus_ttl` seconds; a change in Menu
Manager shows at once.

```json
{
    "data": {
        "header": [
            {
                "id": 12, "name": "Products", "link": "/products", "type": "link", "moduleAlias": "", "moduleTag": "",
                "page": "", "category": "", "mobileAction": "", "iconCss": "fa fa-box",
                "icon": "https://www.example.com/storage/media/menumanager/products.png", "linkTagImage": "",
                "targetVersion": "", "loginRequired": false,
                "url": "https://www.example.com/products",
                "child": [ { "id": 13, "name": "Phones", "link": "/phones", "url": "https://www.example.com/phones", "...": "..." } ]
            }
        ],
        "footer": []
    }
}
```

`link` is the path as typed in the admin, and `url` the full address in the language and platform asked for (empty for a
heading). Items with `loginRequired: true` are included: hide them when the visitor is not signed in. An item with the
`type` `module` names its module in `moduleAlias` or `moduleTag`; get it with `load-module`.

### `GET /api/hashtagcms/public/sites/v1/load-data-mobile`
Same as `/load-data`, but excludes the `html` field to reduce payload size.

### `GET /api/hashtagcms/public/service/v1/load-module` and `load-hook`
One module, or one hook with its modules, of a page. Same parameters as `load-data`, plus `name` (the module or hook
alias), plus `format` (optional).

**Response**: `{"module": {...}}` or `{"hook": {...}}`, with no `meta`. A module has `id`, `name`, `alias`,
`viewName`, `dataType`, `data` and `moduleProps`; a hook has `id`, `name`, `alias`, `direction` and its `modules`.
`400` without `name`, `404` when the alias is not on the page.

With `format=html` the answer is the HTML alone (`text/html`, no JSON): the module (or each of the hook's modules)
rendered through its theme view, as the website renders it, without the page layout. Without `format`, or with any
other value, the answer is JSON. Errors are JSON either way. With `format=html`, `withCss=true` adds the theme's and the category's stylesheets
(from their header and footer content) before the HTML, and `withJs=true` their scripts after it. Without
`format=html` the two flags add `css` and `js` lists to the JSON instead (`{"href"}`, `{"src"}` or `{"inline"}`, plus
the tag's other attributes). See [Headless API](13-api-headless.md#4a-load-one-module-or-one-hook).

### `GET /api/hashtagcms/public/sites/v1/blog/latests`
Fetches a list of the latest blog posts.

**Parameters**:
-   `site`: (Required), `lang`: (Optional).
-   `category`: (Optional) Category link rewrite, such as `blog`.
-   `limit`: (Optional) Number of items (default: 10).

**Response**: a list of posts.
```json
[
    { "id": 1, "title": "Post Title", "linkRewrite": "post-title", "author": "...", "description": "...",
      "pageContent": "<p>...</p>", "createdAt": "..." }
]
```

### `GET /api/hashtagcms/public/sites/v1/blog/story`
One published blog post, with the same keys as `blog/latests`.

**Parameters**:
-   `site`, `lang`: as for `blog/latests` (or the `x-site` and `x-lang` headers).
-   `category`: (Optional) Category link rewrite, such as `blog`.
-   `link_rewrite`: The post's slug.

**Response**: the post object, or `404` with `{"message": "Blog post not found", "status": 404}`.

---

## Comments

### `GET /api/hashtagcms/public/common/v1/comments`
Comments of a category and/or page, without e-mail addresses.

**Parameters**: `site` (or `x-site`), `category_id` and/or `page_id`, `order` (`desc` by default, or `asc`).

**Response**: a list of `{id, parent_id, name, comment, category_id, page_id, user_id, created_at}`. An empty list
when neither id is given; `400` for an unknown site.

### `POST /api/hashtagcms/public/common/v1/comment`
**Body**: `site`, `name`, `email`, `comment`, `category_id`, and optionally `page_id` and `parent_id`.

The comment is sanitized. The user is taken from a bearer token when one is sent; a caller with the internal key may
send `user_id` instead. Throttled by `throttle_comment`.

**Response**: `{"success": true, "message": "Comment has been posted.", "site_id": 1, "count": 12}`. `400` with field
errors, `422` for a non-numeric id.

---

## Configuration

### `GET /api/hashtagcms/public/configs/v1/site-configs`
Returns global site settings required for app initialization.
-   **Parameters**: `site` (required); `lang` and `platform` (optional, default: the site's defaults).
-   **Response**: `site`, `defaultData`, `langs`, `platforms`, `categories`, `categoryProps`, `categoryPropsMapping`,
    `currencies`, `zones`, `countries`, `props` (and `festivals` when one is on).

---

## User Authentication

### `POST /api/hashtagcms/public/user/v1/login`
**Body**:
```json
{
    "email": "user@res.com",
    "password": "password"
}
```
**Response**:
```json
{
    "user": { ... },
    "token": {
        "access_token": "...",
        "scope": ["*"],
        "expires_at": "..."
    }
}
```
Wrong credentials: `422` with `{"message": "Email or password is incorrect."}`. Throttled by `throttle_login`.

### `POST /api/hashtagcms/public/user/v1/register`
**Body**:
```json
{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password"
}
```
**Response**: the same as login (`user` and `token`); `422` with the field errors. Throttled by `throttle_register`.

### `POST /api/hashtagcms/public/user/v1/password/forgot`
**Body**: `email`.

Mails the reset link (the frontend's `password/reset/{token}` page). The answer is always the same,
`{"success": true, "message": "..."}`, whether or not an account uses the e-mail and even when the mail could not be
sent (that is logged), so the endpoint never shows which e-mails are registered. A caller with the internal key gets
`{"success": true, "token": "..."}` instead and sends its own mail; only that caller is told `422` when no account
uses the e-mail. Throttled by `throttle_password`.

### `POST /api/hashtagcms/public/user/v1/password/reset`
**Body**: `email`, `token`, `password`, `password_confirmation`.

**Response**: `{"success": true, "status": "SUCCESS"}`, or `422` with `status` `INVALID_TOKEN` (an unknown e-mail
gets the same answer). Only a caller with the internal key sees `INVALID_USER`. A new password also revokes the
user's API tokens.

---

## Protected User Routes
Requires Header: `Authorization: Bearer <access_token>`

### `GET /api/hashtagcms/user/v1/me`
Returns the authenticated user's profile data, as `{"data": {...}}`. `GET user/v1/validate` answers the same, for
services that check a token.

### `POST /api/hashtagcms/user/v1/logout`
Revokes the current token. **Response**: `{"message": "Logged out successfully"}`.

---

### `POST /api/hashtagcms/user/v1/profile`
Updates the authenticated user's profile information.

**Authentication**: Bearer Token Required

**Body**:
```json
{
    "name": "Jane Doe",
    "mobile": "+1234567890",
    "father_name": "John Doe Sr.",
    "gender": "Male"
}
```
`name` and `mobile` are required; `mother_name` and `date_of_birth` are optional too. Throttled by `throttle_profile`.
**Response**:
```json
{
    "message": "Profile updated successfully",
    "user": { ... }
}
```

---

### `POST /api/hashtagcms/public/kpi/v1/publish`
Publishes user analytics data (visits/views).

**Authentication**: Public (Server-side validation)

**Body**:
```json
{
    "site": "htcms",
    "categoryId": 1,
    "pageId": 10
}
```
**Response**: `{"success": true, "message": "Analytics published"}`. Throttled by `throttle_analytics`.

---

## Forms

### `POST /api/hashtagcms/public/common/v1/contact`
**Body**: `site` (or `site_id`), `name`, `email`, `comment`, optional `phone`. Throttled by `throttle_contact`.

**Response**: `{"success": true, "message": "Information have been saved successfully."}`; `400` with field errors.

### `POST /api/hashtagcms/public/common/v1/newsletter`
**Body**: `site` (or `site_id`), `email`. Throttled by `throttle_subscribe`. `common/v1/subscribe` and
`common/v1/configure` are deprecated aliases.

**Response**: `{"success": true, "message": "Thank you."}`

---

## Private (admins, or Staff with `clear-cache`)

Need `Authorization: Bearer <token>` of an admin, or of a Staff user whose role has the `clear-cache` permission
(since 3.1.5, given to no role by default). Anyone else, a `Visitor` included, gets `403`. Throttled by `throttle_admin`. The
clear calls are **POST only**; a `GET` answers `405`.

| Endpoint | Does |
|---|---|
| `GET private/cache/v1/keys?pattern=*` | Lists cache keys |
| `POST private/cache/v1/clear-site-config` | Clears a site's config cache (`site` or `x-site`) |
| `POST private/cache/v1/clear-load-data` | Clears a site's load-data cache (`site` or `x-site`) |
| `POST private/cache/v1/clear-all` | Clears the whole cache |
| `POST private/cache/v1/clear-key` | Clears one key (`key`) |

---

## System

### `GET /api/hashtagcms/health-check`
**Response**: `{"result": "okay"}`
