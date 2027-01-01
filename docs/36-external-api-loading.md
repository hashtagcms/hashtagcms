# External API Loading Functionality

HashtagCMS supports loading configuration and data from an External API source, enabling Headless and Microservice architectures. This functionality allows a frontend application (or an instance of HashtagCMS) to fetch its entire site structure, content, and settings from a central HashtagCMS server.

## Overview

The **Client** (the site requesting data) reads the public API of the **Server** (the central CMS). It names each
site by its **Site Context**, a unique identifier for each site (e.g., `web`, `app`, `blog`). The public endpoints
need no secret.

The Server's `HASHTAGCMS_API_INTERNAL_KEY` is for frontends that send it as `X-Htcms-Internal-Key` (the Java
edition does in api mode): the rate limits then count the visitors' IPs (from `X-Forwarded-For`) instead of the
frontend's own. The Laravel Client does not send it.

The quickest setup is `php artisan cms:setup-standalone` on the Client: it publishes the views and assets, asks for the
Server's URL and writes `HASHTAGCMS_ENABLE_EXTERNAL_API=true` and `HASHTAGCMS_EXTERNAL_API_BASE_URL` to `.env`.

To enable and configure External API loading, you must update your `config/hashtagcms.php` file on the **Client**. These settings are nested under the `externals` array:

```php
'externals' => [
    'enable_external_api' => env('HASHTAGCMS_ENABLE_EXTERNAL_API', false),
    'external_api_base_url' => env('HASHTAGCMS_EXTERNAL_API_BASE_URL', env('APP_URL')),
    // ... other endpoints
],
```

To enable External API loading, you need to configure the connection on the **Client** application (the one fetching the data).

### 1. Enable External API
Update your `.env` file to point to the remote HashtagCMS API:

```env
HASHTAGCMS_ENABLE_EXTERNAL_API=true
HASHTAGCMS_CONFIG_API=https://api.yoursite.com/api/hashtagcms/public/configs/v1/site-configs
HASHTAGCMS_DATA_API=https://api.yoursite.com/api/hashtagcms/public/sites/v1/load-data
```

### 2. Define Domains
In `config/hashtagcms.php`, the `domains` array maps the **Hostname** to a **Context**.
*   **Key**: The domain/host of your client application.
*   **Value**: The site context name.

```php
'domains' => [
    // format: 'domain.com' => 'context'
    'www.my-client-site.com' => 'htcms',
    'localhost' => 'htcms',
],
```

## How It Works

When `HashtagCMS` resolves a request (`SiteConfigResolver` in the frontend pipeline), it checks if `HASHTAGCMS_ENABLE_EXTERNAL_API` is `true`.

### 1. Context Resolution
The system determines the current **Site Context** based on the request domain (using the `domains` config, since
this frontend has no `sites` table of its own).
*   Example: Request to `www.mysite.com` -> Context: `web`.

### 2. API Request
The system sends a request to the configured External API URL with the following parameters:
*   `site`: The resolved context (e.g., `web`).
*   **Query Parameters**: All original query parameters from the client request (e.g., `?page=2`, `?category=news`) are merged and forwarded to the API.

### 3. Response Handling
The configuration or data returned by the API is processed and used to render the page, just as if it came from the local database.

### 4. Menus
The menus made in [Menu Manager](51-menu-manager.md) on the Server come from its `sites/v1/menus` endpoint (Server 3.1.6 or
later), when a view calls `htcms_get_menu()`. The Client keeps them for `external_config_cache_ttl` minutes. When the Server
doesn't answer, the menu is empty, the reason is in the log, and the Client asks again after a minute.

## Troubleshooting

### Error: "No site matches this domain"
*   **Cause**: The request's host is not in the domain mapping (the port and a leading `www.` don't count).
*   **Fix**: Ensure domain is correctly mapped in `config/hashtagcms.php` under `domains`.

### Data Not Updating
*   **Cause**: Caching or missing query parameters.
*   **Fix**: The refactored `DataLoader` ensures query parameters are forwarded. Clear the cache on both Client and Server if issues persist.
