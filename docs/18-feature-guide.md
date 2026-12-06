# Extended Feature Guide

The core of HashtagCMS is open source (MIT): everything in this repository is free, with no limit on users or sites.
Some extra capabilities come with the separate **`hashtagcms-extended`** package, which needs an activation key.

## What is where
1.  **Core (this repository, free)**: the full CMS: multi-site, multi-platform, multi-language, modules, themes,
    the API, admin, roles and permissions, caching, analytics events and log export.
2.  **Extended (`hashtagcms-extended`, activation key)**: MongoDB support, SSO and the Figma integration. SSO and
    Figma are still in development.

## Activating Extended Features
1.  **Install** the `hashtagcms-extended` package (see its README for access to the package).
2.  **Activate**: get an activation key from the [HashtagCMS Website](https://www.hashtagcms.org) and add it to `.env`:
    ```ini
    HASHTAGCMS_PRO_LICENSE_KEY="your-key"
    ```
3.  **Clear Cache**: run `php artisan config:clear`.

## Logic
The system uses `HashtagCMSExtended\Models\License` to verify features at runtime.
```php
if (License::hasFeature('mongodb')) {
    // enable mongo driver
}
```

## Validation
Validation checks:
-   **Signature**: Is the token authentically signed?
-   **Expiry**: Is the date valid?
-   **Domain**: Does the request domain match?
