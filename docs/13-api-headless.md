# API & Headless CMS Guide

HashtagCMS is built with an API-first approach, making it perfect for use as a headless CMS for mobile apps, SPAs, and any frontend framework.

## API Overview

### Base URL Structure

```
http://your-domain.com/api/hashtagcms/
```

`api/hashtagcms` is the prefix, set by `HASHTAGCMS_API_PREFIX`. The Java edition's API has the same paths after its
prefix, which is `/api` (under its `/hashtag-cms` context path by default): PHP's
`/api/hashtagcms/public/sites/v1/load-data` is Java's `/hashtag-cms/api/public/sites/v1/load-data`. A client that works
with both just takes the base URL, prefix included, as a setting.

### API Versions

- **v1**: Current stable version
- All endpoints are versioned: `/v1/endpoint`

### Authentication

HashtagCMS uses Laravel Sanctum for API authentication. Public endpoints (such as site configs and load-data) do not require authentication.

#### Public Endpoints
No authentication required:
- Health check
- Site configuration (`/api/hashtagcms/public/configs/v1/site-configs`)
- Load page data (`/api/hashtagcms/public/sites/v1/load-data`), one module or one hook
- Menus (`/api/hashtagcms/public/sites/v1/menus`, see the [API Reference](30-api-reference.md#get-apihashtagcmspublicsitesv1menus))
- Blog posts, comments, contact and newsletter forms, analytics
- User registration, login and password reset

#### Protected Endpoints
Require authentication token:
- User profile (`/api/hashtagcms/user/v1/me`, `profile`, `logout`)
- Cache management (`/api/hashtagcms/private/cache/v1/*`, admins or Staff with the `clear-cache` permission)

## Available API Endpoints

### 1. Health Check

**Endpoint**: `GET /api/hashtagcms/health-check`

**Purpose**: Check if API is running

**Authentication**: None

**Request**:
```bash
curl -X GET "http://your-domain.com/api/hashtagcms/health-check"
```

**Response**:
```json
{
    "result": "okay"
}
```

### 2. Site Configuration

**Endpoint**: `GET /api/hashtagcms/public/configs/v1/site-configs`

**Purpose**: Everything an app needs before it draws its first screen: the site, its languages, platforms,
categories, currencies, zones, countries and site properties.

**Authentication**: None

**Parameters** (query string, or the header in brackets):
- `site` (`x-site`, required): the site's context
- `lang` (`x-lang`, optional): language ISO code, such as `en`. Default: the site's default language
- `platform` (`x-platform`, optional): platform link rewrite, such as `web`. Default: the site's default platform

**Request**:
```bash
curl "http://your-domain.com/api/hashtagcms/public/configs/v1/site-configs?site=htcms"
```

**Response** (shortened):
```json
{
    "site": { "id": 1, "name": "My Site", "title": "My Site", "context": "htcms", "domain": "example.com" },
    "defaultData": { "langId": 1, "platformId": 1 },
    "langs": [ { "id": 1, "name": "English", "isoCode": "en" } ],
    "platforms": [ { "id": 1, "name": "Desktop", "linkRewrite": "web" } ],
    "categories": [ { "id": 5, "name": "About" }, { "id": 8, "name": "Blog" } ],
    "categoryProps": [
        { "id": 1, "name": "bannerColor", "value": "#0f172a", "description": "" },
        { "id": 2, "name": "showSidebar", "value": "1", "description": "" }
    ],
    "categoryPropsMapping": [
        { "categoryId": 5, "propIds": [1, 2] },
        { "categoryId": 8, "propIds": [1] }
    ],
    "currencies": [ ... ],
    "zones": [ ... ],
    "countries": [ ... ],
    "props": [ ... ]
}
```

A missing `site` answers `400`; an unknown one `404`, both as `{"message": "...", "status": 4xx}`.

`categoryProps` (since 3.1.6) has the [category properties](08-categories.md#category-properties) this site uses on the
requested platform, each one once, in the requested language. `categoryPropsMapping` says which category has which of them;
a category without any is not listed. Both are empty lists when there are none.

### 3. Load Page Data

**Endpoint**: `GET /api/hashtagcms/public/sites/v1/load-data`

**Purpose**: One page as the admin built it: the category, its theme, every hook with the modules placed in it and
their data, and the rendered HTML.

**Authentication**: None

**Parameters** (query string, or the header in brackets):
- `site` (`x-site`, required): the site's context
- `lang` (`x-lang`, required): language ISO code, such as `en`
- `platform` (`x-platform`, required): platform link rewrite, such as `web` (the default **Desktop** platform)
- `category` (`x-category`, required): category link rewrite or id. It can include the page: `blog/hello-world`
- `microsite` (`x-microsite`, optional): microsite id

Each value must be a single value: `?site[]=a` answers `400`.

**Request**:
```bash
curl "http://your-domain.com/api/hashtagcms/public/sites/v1/load-data?site=htcms&lang=en&platform=web&category=about"
```

**Response** (shortened):
```json
{
    "status": 200,
    "isLoginRequired": false,
    "isContentFound": true,
    "totalModules": 4,
    "html": "<!DOCTYPE html>...",
    "meta": {
        "site": { ... },
        "platform": { ... },
        "lang": { ... },
        "category": { "id": 5, "name": "About", "categoryProps": { "bannerColor": "#0f172a" } },
        "page": { ... },
        "theme": {
            "hooks": [
                { "alias": "HOOK_HEADER", "modules": [ { "alias": "MODULE_HEADER", "data": [ ... ] } ] }
            ]
        },
        "props": [ ... ]
    }
}
```

A missing value answers `400` (`Site context is missing`, `Lang is missing`, `Platform is missing`,
`Category is missing`); an unknown site, language, platform or category answers `404`. Your frontend draws each
module by its `alias`.

`meta.category.categoryProps` (since 3.1.6) has the category's [properties](08-categories.md#category-properties) for
the requested platform, as name and value: the requested language's value if there is one, or else the property's own.
Without any property it is an empty list (`[]`), like `moduleProps`.

### 4. Load Data for Mobile

**Endpoint**: `GET /api/hashtagcms/public/sites/v1/load-data-mobile`

**Purpose**: The same as load-data, without `html`, so the answer is smaller.

**Parameters**: the same as load-data.

```bash
curl "http://your-domain.com/api/hashtagcms/public/sites/v1/load-data-mobile?site=htcms&lang=en&platform=web&category=blog"
```

### 4a. Load One Module or One Hook

**Endpoints**:
- `GET /api/hashtagcms/public/service/v1/load-module?name=<module alias>`
- `GET /api/hashtagcms/public/service/v1/load-hook?name=<hook alias>`

**Parameters**: the load-data parameters (`site`, `lang`, `platform`, `category`), plus `name`, plus `format`
(optional).

**Response**: only the module, or only the hook with its modules:

```json
{"module": {"id": 1, "name": "Header", "alias": "MODULE_HEADER", "viewName": "header", "dataType": "Query",
            "data": [...], "moduleProps": []}}
```

```json
{"hook": {"id": 1, "name": "Header", "alias": "HOOK_HEADER", "direction": "vertical",
          "modules": [{"id": 1, "name": "Header", "alias": "MODULE_HEADER", ...}]}}
```

A module has only these seven fields; its query, cache and admin settings are not in the answer. There is no `meta`:
the caller already knows the site, language, platform and category it asked for (load-data has the page's meta).
A missing `name` answers `400`; an alias that is not on the page answers `404`.

**HTML**: add `format=html` and the answer is the HTML alone (`Content-Type: text/html`), with no JSON: the module
rendered through its theme view, exactly as the website renders it. For a hook it is all of its modules, one after
another. Without `format`, or with any other value, the answer is the JSON above. Errors (`400`, `404`) are JSON
either way.

```bash
curl "http://your-domain.com/api/hashtagcms/public/service/v1/load-module?name=MODULE_HEADER&site=htcms&lang=en&platform=web&category=/&format=html"
```

```html
<!-- header-start -->
<header class="...">...</header>
```

**CSS and JS with the HTML**: with `format=html`, add `withCss=true` and/or `withJs=true` to put the theme's and the
category's stylesheets and scripts around the HTML, so it can be shown on a page that does not load the theme:
- `withCss`: every `<link rel="stylesheet">` and `<style>` tag of the theme's header and footer content, then the
  category's, goes before the HTML.
- `withJs`: every `<script>` tag of the same four places, in the same order, goes after the HTML.
- Other tags there (such as `<meta>`) are left out. `false`, `0`, `no` and `off` turn a flag off. Without
  `format=html` the two flags add `css` and `js` lists to the JSON (below).

```bash
curl "http://your-domain.com/api/hashtagcms/public/service/v1/load-module?name=MODULE_HEADER&site=htcms&lang=en&platform=web&category=/&format=html&withCss=true&withJs=true"
```

```html
<link rel="stylesheet" href="/assets/hashtagcms/fe/modern/css/app.css" />
<!-- header-start -->
<header class="...">...</header>
<script src="/assets/hashtagcms/fe/modern/js/app.js"></script>
```

**CSS and JS in the JSON**: without `format=html`, the same `withCss` and `withJs` add `css` and `js` lists beside
`module` (or `hook`), with the same tags in the same order, so a JavaScript or mobile client can load them itself:

```json
{
  "module": {...},
  "css": [{"href": "/assets/hashtagcms/fe/modern/css/app.css"}, {"inline": ".promo{color:red}"}],
  "js":  [{"src": "/assets/hashtagcms/fe/modern/js/app.js", "defer": true}, {"inline": "var x = 1;", "type": "module"}]
}
```

A stylesheet is `{"href": ...}`, a script `{"src": ...}`, and an inline `<style>` or `<script>` is `{"inline": ...}`.
Each also has the tag's other attributes (`media`, `integrity`, `type`, `defer`, ...); an attribute with no value,
such as `defer`, is `true`. With no stylesheets or scripts the list is `[]`. Without the flags the JSON is unchanged.

What the HTML holds:
- Only the module's own markup, plus the stylesheets and scripts asked for with `withCss` and `withJs`. The page
  layout and anything a view adds with `@push` are not in it.
- Links are built from the address the API was called on, as the website builds them from its own.
- A Static module comes back as its stored content.
- A module whose view fails is left out and logged, as on the website.
- A form in the module has an empty CSRF token, because the API has no session.

### 5. User Registration

**Endpoint**: `POST /api/hashtagcms/public/user/v1/register`

**Purpose**: Create a visitor account and sign it in.

**Authentication**: None (throttled by `throttle_register`)

**Request Body**: `name`, `email` (not used by another account) and `password` (6 characters or more).

```bash
curl -X POST "http://your-domain.com/api/hashtagcms/public/user/v1/register" \
  -H "Content-Type: application/json" \
  -d '{"name": "John Doe", "email": "john@example.com", "password": "secure_password"}'
```

**Response**:
```json
{
    "user": { "id": 7, "name": "John Doe", "email": "john@example.com", "userType": "Visitor" },
    "token": {
        "access_token": "1|abc123def456...",
        "scope": ["*"],
        "expires_at": "2027-12-08T10:00:00.000000Z"
    }
}
```

Validation errors answer `422` with the field errors.

### 6. User Login

**Endpoint**: `POST /api/hashtagcms/public/user/v1/login`

**Authentication**: None (throttled by `throttle_login`)

**Request Body**: `email`, `password`.

```bash
curl -X POST "http://your-domain.com/api/hashtagcms/public/user/v1/login" \
  -H "Content-Type: application/json" \
  -d '{"email": "john@example.com", "password": "secure_password"}'
```

**Response**: the same shape as registration (`user` and `token`). Wrong credentials answer `422` with
`{"message": "Email or password is incorrect."}`. The token lasts one year (`login_session` in
`config/hashtagcmsapi.php`).

### 7. Get User Profile

**Endpoint**: `GET /api/hashtagcms/user/v1/me`

**Authentication**: Bearer Token (required)

```bash
curl "http://your-domain.com/api/hashtagcms/user/v1/me" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" -H "Accept: application/json"
```

**Response**:
```json
{
    "data": {
        "id": 7,
        "name": "John Doe",
        "email": "john@example.com",
        "emailVerifiedAt": null,
        "userType": "Visitor",
        "profile": { "fatherName": null, "mobile": "+1234567890", "dateOfBirth": null, "gender": null }
    }
}
```

`GET /api/hashtagcms/user/v1/validate` answers the same, for services that check a token.

### 8. Publish Analytics (KPI)

**Endpoint**: `POST /api/hashtagcms/public/kpi/v1/publish`

**Purpose**: Record a category or page view.

**Authentication**: None (throttled by `throttle_analytics`)

**Request Body**:
```json
{
    "site": "htcms",
    "categoryId": 2,
    "pageId": 10
}
```

```bash
curl -X POST "http://your-domain.com/api/hashtagcms/public/kpi/v1/publish" \
  -H "Content-Type: application/json" \
  -d '{"site": "htcms", "categoryId": 1}'
```

**Response**: `{"success": true, "message": "Analytics published"}`. A non-numeric id answers `422`.

### 9. Blog Posts

**Endpoints**:
- `GET /api/hashtagcms/public/sites/v1/blog/latests`: the newest posts
- `GET /api/hashtagcms/public/sites/v1/blog/story`: one post

**Authentication**: None

**Parameters**:
- `site` (`x-site`, required): the site's context
- `lang` (`x-lang`, optional): language ISO code
- `category` (optional): the blog category's link rewrite, such as `blog`
- `limit` (latests only, optional): number of posts (default `10`)
- `link_rewrite` (story only): the post's slug

```bash
curl "http://your-domain.com/api/hashtagcms/public/sites/v1/blog/latests?site=htcms&category=blog&limit=5"
```

**Response** of `blog/latests`: a list of posts. `blog/story` answers one post, or `404` with
`{"message": "Blog post not found", "status": 404}`.
```json
[
    {
        "id": 1,
        "title": "My Blog Post",
        "linkRewrite": "my-blog-post",
        "author": "Admin",
        "description": "...",
        "pageContent": "<p>...</p>",
        "createdAt": "2026-01-01 10:00:00"
    }
]
```

### 10. Cache Management (Private)

The cache endpoints need a **Sanctum token** of an admin, or a Staff user whose role has the `clear-cache` permission (since 3.1.5; no role has it by default, tick it in Roles rights); anyone else, a `Visitor` included, gets `403`. They are throttled by `throttle_admin`. Run them behind a VPN where you can.

**Base Path**: `/api/hashtagcms/private/cache/v1/`

**Headers**: `Authorization: Bearer <token>` (from User Login). The two clear-by-site calls also need the site,
as `site` or `x-site`.

Every call that clears is **POST only**. A `GET` on one answers `405` with an `Allow: POST` header, so a link
preview or an image tag cannot clear your cache.

#### 10.1 List Keys
**Endpoint**: `GET /api/hashtagcms/private/cache/v1/keys`

**Parameters**: `pattern` (optional): key pattern filter (default `*`)

**Response**: `{"success": true, "count": 3, "data": ["...", "..."]}`

#### 10.2 Clear Site Config
**Endpoint**: `POST /api/hashtagcms/private/cache/v1/clear-site-config`
**Response**: `{"success": true, "message": "Cleared 2 site config entries for site 'htcms'", "keys_cleared": 2}`

#### 10.3 Clear Load Data
**Endpoint**: `POST /api/hashtagcms/private/cache/v1/clear-load-data`
**Response**: `{"success": true, "message": "Cleared 5 load data entries for site 'htcms'", "keys_cleared": 5}`

#### 10.4 Clear All
**Endpoint**: `POST /api/hashtagcms/private/cache/v1/clear-all`
**Response**: `{"message": "Cache cleared successfully", "status": 200}`

#### 10.5 Clear Specific Key
**Endpoint**: `POST /api/hashtagcms/private/cache/v1/clear-key` with `key` in the body
**Response**: `{"message": "Cache key '...' cleared successfully", "status": 200}`; `400` without `key`.

---

### 11. User Logout

**Endpoint**: `POST /api/hashtagcms/user/v1/logout`

**Purpose**: Revoke the current Sanctum token.

**Authentication**: Bearer Token (required)

```bash
curl -X POST "http://your-domain.com/api/hashtagcms/user/v1/logout" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE"
```

**Response**: `{"message": "Logged out successfully"}`

---

### 12. Update User Profile

**Endpoint**: `POST /api/hashtagcms/user/v1/profile`

**Authentication**: Bearer Token (required, throttled by `throttle_profile`)

**Request Body**: `name` and `mobile` (required); `father_name`, `mother_name`, `date_of_birth`, `gender` (optional).

```bash
curl -X POST "http://your-domain.com/api/hashtagcms/user/v1/profile" \
  -H "Authorization: Bearer YOUR_TOKEN_HERE" \
  -H "Content-Type: application/json" \
  -d '{"name": "John Updated", "mobile": "+1234567890"}'
```

**Response**: `{"message": "Profile updated successfully", "user": {...}}`

---

### 13. Submit Contact Form

**Endpoint**: `POST /api/hashtagcms/public/common/v1/contact`

**Authentication**: None (throttled by `throttle_contact`)

**Request Body**: `site` (or `site_id`), `name`, `email`, `comment`, and optionally `phone`.

```bash
curl -X POST "http://your-domain.com/api/hashtagcms/public/common/v1/contact" \
  -H "Content-Type: application/json" \
  -d '{"site": "htcms", "name": "Jane", "email": "jane@example.com", "comment": "Hello"}'
```

**Response**: `{"success": true, "message": "Information have been saved successfully."}`. Field errors answer
`400` with `{"success": false, "message": {...}}`.

---

### 14. Newsletter Subscribe

**Endpoint**: `POST /api/hashtagcms/public/common/v1/newsletter`

**Authentication**: None (throttled by `throttle_subscribe`)

**Request Body**: `site` (or `site_id`) and `email`.

```bash
curl -X POST "http://your-domain.com/api/hashtagcms/public/common/v1/newsletter" \
  -H "Content-Type: application/json" \
  -d '{"site": "htcms", "email": "subscriber@example.com"}'
```

**Response**: `{"success": true, "message": "Thank you."}`

> **Note**: The following are **deprecated aliases** for this endpoint (kept for backward compatibility); use `/common/v1/newsletter` for new integrations:
> - `POST /api/hashtagcms/public/common/v1/subscribe`
> - `POST /api/hashtagcms/public/common/v1/configure`

Password reset and comments are in the [API Reference](30-api-reference.md).

## API Configuration

### Endpoint Configuration

A Laravel frontend that reads its content from another HashtagCMS (`HASHTAGCMS_ENABLE_EXTERNAL_API=true`, see
[External API Loading](36-external-api-loading.md)) finds the endpoints with these settings, under the `externals`
key of `config/hashtagcms.php`:

```env
# Base URL for all external calls (Used as default prefix)
HASHTAGCMS_EXTERNAL_API_BASE_URL=http://your-api-domain.com

# Specific Endpoint Overrides (Optional)
HASHTAGCMS_CONFIG_API=                 # Default: {BASE}/api/hashtagcms/public/configs/v1/site-configs
HASHTAGCMS_DATA_API=                   # Default: {BASE}/api/hashtagcms/public/sites/v1/load-data
HASHTAGCMS_LOGIN_API=                  # Default: {BASE}/api/hashtagcms/public/user/v1/login
HASHTAGCMS_LOGOUT_API=                 # Default: {BASE}/api/hashtagcms/user/v1/logout
HASHTAGCMS_USER_ME_API=                # Default: {BASE}/api/hashtagcms/user/v1/me
HASHTAGCMS_USER_PROFILE_UPDATE_API=    # Default: {BASE}/api/hashtagcms/user/v1/profile
HASHTAGCMS_PUBLISH_API=                # Default: {BASE}/api/hashtagcms/public/kpi/v1/publish
HASHTAGCMS_CONTACT_API=                # Default: {BASE}/api/hashtagcms/public/common/v1/contact
HASHTAGCMS_SUBSCRIBE_API=              # Default: {BASE}/api/hashtagcms/public/common/v1/subscribe
HASHTAGCMS_MENUS_API=                  # Default: {BASE}/api/hashtagcms/public/sites/v1/menus
```

### Domain Mapping

```php
'domains' => [
    'api.example.com' => 'htcms',
    'api.site2.com' => 'site2',
],
```

## Using as Headless CMS

The examples read one page with `load-data-mobile` and draw each hook's modules. Put your own site context in
`SITE`, and draw each module the way you like by its `alias`.

### React Example

```javascript
import React, { useState, useEffect } from 'react';

const API = 'http://api.example.com/api/hashtagcms/public';
const SITE = 'htcms';

function Page({ slug }) {
    const [data, setData] = useState(null);

    useEffect(() => {
        const query = new URLSearchParams({ site: SITE, lang: 'en', platform: 'web', category: slug });
        fetch(`${API}/sites/v1/load-data-mobile?${query}`)
            .then(response => response.json())
            .then(setData);
    }, [slug]);

    if (!data) return <div>Loading...</div>;
    if (data.status !== 200) return <div>{data.message}</div>;

    return (
        <div>
            <h1>{data.meta.category.title}</h1>
            {data.meta.theme.hooks.map(hook => (
                <section key={hook.alias}>
                    {hook.modules.map(module => (
                        <div key={module.alias}>{/* draw module.data by module.alias */}</div>
                    ))}
                </section>
            ))}
        </div>
    );
}
```

### Vue.js Example

```vue
<template>
    <div v-if="!data">Loading...</div>
    <div v-else>
        <h1>{{ data.meta.category.title }}</h1>
        <section v-for="hook in data.meta.theme.hooks" :key="hook.alias">
            <div v-for="module in hook.modules" :key="module.alias">
                <!-- draw module.data by module.alias -->
            </div>
        </section>
    </div>
</template>

<script>
const API = 'http://api.example.com/api/hashtagcms/public';

export default {
    data() {
        return { data: null };
    },
    mounted() {
        const query = new URLSearchParams({ site: 'htcms', lang: 'en', platform: 'web', category: this.$route.params.slug });
        fetch(`${API}/sites/v1/load-data-mobile?${query}`)
            .then(response => response.json())
            .then(data => { this.data = data; });
    }
}
</script>
```

### Mobile App (React Native)

```javascript
import React, { useState, useEffect } from 'react';
import { View, Text, ScrollView, ActivityIndicator } from 'react-native';

const API_BASE = 'http://api.example.com/api/hashtagcms/public';
const SITE = 'htcms';

function PageScreen({ route }) {
    const [data, setData] = useState(null);
    const { slug } = route.params;

    useEffect(() => {
        fetch(`${API_BASE}/sites/v1/load-data-mobile?site=${SITE}&lang=en&platform=android&category=${slug}`)
            .then(response => response.json())
            .then(setData)
            .catch(console.error);
    }, [slug]);

    if (!data) {
        return <ActivityIndicator size="large" />;
    }

    return (
        <ScrollView>
            <Text style={{ fontSize: 24 }}>{data.meta.category.title}</Text>
            {data.meta.theme.hooks.flatMap(hook => hook.modules).map(module => (
                <View key={module.alias}>
                    <Text style={{ fontSize: 18 }}>{module.alias}</Text>
                </View>
            ))}
        </ScrollView>
    );
}
```

The `android` platform must exist on the site (**Admin > Sites > Site Settings > Platforms**); use `web` until it
does.

## Authentication Flow

### 1. Register User

```javascript
async function register(name, email, password) {
    const response = await fetch('http://api.example.com/api/hashtagcms/public/user/v1/register', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ name, email, password })
    });
    const data = await response.json();
    if (!response.ok) throw data; // 422 with the field errors

    localStorage.setItem('token', data.token.access_token);
    return data.user;
}
```

### 2. Login User

```javascript
async function login(email, password) {
    const response = await fetch('http://api.example.com/api/hashtagcms/public/user/v1/login', {
        method: 'POST',
        headers: { 'Content-Type': 'application/json', 'Accept': 'application/json' },
        body: JSON.stringify({ email, password })
    });
    const data = await response.json();
    if (!response.ok) throw data; // 422: "Email or password is incorrect."

    localStorage.setItem('token', data.token.access_token);
    return data.user;
}
```

### 3. Make Authenticated Requests

```javascript
async function getProfile() {
    const token = localStorage.getItem('token');

    const response = await fetch('http://api.example.com/api/hashtagcms/user/v1/me', {
        headers: {
            'Authorization': `Bearer ${token}`,
            'Accept': 'application/json'
        }
    });

    return (await response.json()).data;
}
```

## API Best Practices

### 1. Error Handling

```javascript
async function fetchData(url) {
    const response = await fetch(url);
    const data = await response.json();
    if (!response.ok) {
        throw new Error(data.message || `HTTP error ${response.status}`);
    }
    return data;
}
```

### 2. Caching

The API caches `site-configs`, `load-data`, `load-data-mobile` and `blog/latests` on the server
(`api_cache_enabled` and the `cache_*_ttl` keys in `config/hashtagcmsapi.php`), and saving in the admin clears what
changed. A short client-side cache on top is still useful:

```javascript
const cache = new Map();

async function fetchWithCache(url, ttl = 300000) { // 5 minutes
    const cached = cache.get(url);
    if (cached && Date.now() - cached.timestamp < ttl) {
        return cached.data;
    }
    const data = await fetch(url).then(r => r.json());
    cache.set(url, { data, timestamp: Date.now() });
    return data;
}
```

### 3. Rate Limiting

The forms and sign-in routes are throttled per client IP, each rule with its own counter (`throttle_*` keys in
`config/hashtagcmsapi.php`), so a busy contact form never uses up the login limit. Over the limit answers `429`.
A frontend server that calls the API for its visitors sends `X-Htcms-Internal-Key` (the `internal_key` setting) so
the throttles count the visitors' IPs from `X-Forwarded-For` instead of its own.

### 4. Security

- Always use HTTPS in production
- Keep the internal key (`HASHTAGCMS_API_INTERNAL_KEY`) on servers only, never in browser code
- Store tokens with care in the browser; they last a year unless the user logs out

## Session Handling in Standalone Mode

When running in "External API" or "Standalone" mode (especially in Docker environments without a local database), the default `database` session driver will fail because there is no local database connection to store session data.

To ensure sessions (login state) persist correctly:

1.  **Use `cookie` driver (Recommended for Zero-DB)**:
    This stores the session data encrypted in the user's browser cookie. It works perfectly with load balancers and container restarts without needing external services.

    Update your `.env`:
    ```env
    SESSION_DRIVER=cookie
    ```

2.  **Use `redis` driver (Good for Production)**:
    If you have a Redis service available, this offers high performance and persistence.

    Update your `.env`:
    ```env
    SESSION_DRIVER=redis
    ```

3.  **Avoid `file` driver in Docker**:
    The `file` driver stores sessions on the container's filesystem. These are lost if the container restarts and are not shared between replicas.


## CORS Configuration

The public endpoints can be called from any origin with Laravel's default `config/cors.php` (`'paths' => ['api/*']`).
To allow only your frontends, publish and narrow it:

```php
// config/cors.php
return [
    'paths' => ['api/*'],
    'allowed_methods' => ['*'],
    'allowed_origins' => ['https://your-frontend.com'],
    'allowed_headers' => ['*'],
    'exposed_headers' => [],
    'max_age' => 0,
    'supports_credentials' => false,
];
```

## API Response Formats

Successful calls answer the data itself (see each endpoint above). Errors answer the HTTP status with a JSON body:

```json
{
    "message": "Category not found",
    "status": 404
}
```

Form endpoints (contact, newsletter, comment) answer `{"success": false, "message": {...field errors...}}` with
`400`; sign-in and registration answer `422` with the field errors. An unexpected error answers
`{"message": "Internal server error.", "status": 500}` and is logged; its details never reach the caller. A path
under the API prefix that does not exist answers JSON `404` (or `405` when it exists for another method), never an
HTML page.

## Next Steps

- [API Reference](30-api-reference.md) - Every endpoint, short form
- [Custom Modules](14-custom-modules.md) - Create API endpoints
- [Configuration](26-configuration.md) - API configuration
- [Security](25-middleware-security.md) - Secure your API
