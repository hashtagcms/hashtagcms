# Extended Feature Guide

The core of HashtagCMS is open source (MIT): everything in this repository is free, with no limit on users or sites.
A few extra capabilities live in the separate **`hashtagcms-extended`** package.

## What is where
1.  **Core (this repository)**: the full CMS: multi-site, multi-platform, multi-language, modules, themes,
    the API, admin, roles and permissions, caching, analytics events and log export.
2.  **Extended (`hashtagcms-extended`)**: MongoDB support, SSO and the Figma integration. SSO and Figma are still in
    development.

## Using Extended Features
Install the `hashtagcms-extended` package and follow its own README for its settings, then run
`php artisan config:clear`.
