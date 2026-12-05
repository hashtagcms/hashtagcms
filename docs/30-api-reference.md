# API Reference

HashtagCMS provides a robust REST API for Headless implementations (React, Vue, Mobile Apps).

## Overview
-   **Base URL**: `https://your-domain.com`
-   **Authentication**:
    -   **Public APIs**: No authentication required.
    -   **User APIs**: Require Bearer Token (Sanctum).

### Common Headers
Most public endpoints accept these context headers (or query params):
-   `x-site` (or `site`): Site Context (e.g., `web`).
-   `x-lang` (or `lang`): Language Code (e.g., `en`).
-   `x-platform` (or `platform`): Platform Key (e.g., `web`).

---

## Public Content

### `GET /api/hashtagcms/public/sites/v1/load-data`
Fetches the complete content structure for a specific category/page.

**Parameters**:
-   `category`: (Required) Category link rewrite or ID.
-   `microsite`: (Optional) Microsite ID.
-   *(Plus Common Headers)*

**Response**:
```json
{
    "meta": { "title": "Home", "keywords": "..." },
    "layout": { "name": "basic", "body_content": "..." },
    "zones": [...],
    "modules": [...],
    "html": "<body>...</body>" // it has all the hooks and theme
}
```

### `GET /api/hashtagcms/public/sites/v1/load-data-mobile`
Same as `/load-data`, but excludes the `html` field to reduce payload size.

### `GET /api/hashtagcms/public/sites/v1/blog/latests`
Fetches a list of the latest blog posts.

**Parameters**:
-   `category`: (Optional) Category slug (default: 'blog').
-   `limit`: (Optional) Number of items (default: 10).
-   *(Plus Common Headers)*

**Response**:
```json
{
    "data": [
        { "id": 1, "title": "Post Title", ... }
    ]
}
```

### `GET /api/hashtagcms/public/sites/v1/blog/story`
One published blog post, with the same keys as `blog/latests`.

**Parameters**:
-   `site`, `lang`: as for `blog/latests` (or the `x-site` and `x-lang` headers).
-   `category`: (Optional) Category slug (default: 'blog').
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
-   **Response**: Languages, Currencies, Zones, Country list, etc.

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
        "expires_at": "..."
    }
}
```

### `POST /api/hashtagcms/public/user/v1/register`
**Body**:
```json
{
    "name": "John Doe",
    "email": "john@example.com",
    "password": "password"
}
```

### `POST /api/hashtagcms/public/user/v1/password/forgot`
**Body**: `email`.

Mails the reset link (the frontend's `password/reset/{token}` page). A caller with the internal key gets
`{"success": true, "token": "..."}` instead and sends its own mail. `422` when no account uses the e-mail.
Throttled by `throttle_password`.

### `POST /api/hashtagcms/public/user/v1/password/reset`
**Body**: `email`, `token`, `password`, `password_confirmation`.

**Response**: `{"success": true, "status": "SUCCESS"}`, or `422` with `status` `INVALID_USER` or `INVALID_TOKEN`.

---

## Protected User Routes
Requires Header: `Authorization: Bearer <access_token>`

### `GET /api/hashtagcms/user/v1/me`
Returns the authenticated user's profile data.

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
**Response**: `{"success": true}`

---

## System

### `GET /api/hashtagcms/health-check`
**Response**: `{"result": "okay"}`
