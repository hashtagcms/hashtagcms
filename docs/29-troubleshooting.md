# Troubleshooting

## Installation & Setup
### "Class not found"
-   Run `composer dump-autoload`.
-   If usage involves a new package, ensure it is installed.
-   **JWT Error** (Extended package): If you see `Class "Firebase\JWT\JWT" not found`, run `composer require firebase/php-jwt`.

### "Installation in progress" (423) on /install
Another browser opened `/install` first and owns the install. Finish there, wait 30 minutes for the claim to lapse,
or run `php artisan cms:install-unlock`. Or finish from the terminal: `php artisan cms:install --admin-email=you@example.com`.

### The install finished with warnings
The installer could not change `app/Models/User.php`, `routes/web.php` or make the `public/storage` link (a
customised file, or one the web server cannot write). Its last step says what to do by hand: extend
`HashtagCms\User` in your User model, comment out the `view('welcome')` route, and run `php artisan storage:link`.

### "Key too long" (Migration Error)
-   Edit `app/Providers/AppServiceProvider.php` and add `Schema::defaultStringLength(191);` in the `boot` method.

## Assets & UI
### CSS/JS Returning 404
-   **Publish Assets**: Run `php artisan vendor:publish --tag=hashtagcms.assets --force`.
-   **Check Config**: verify `info.assets_path` in `config/hashtagcms.php`.
-   **Mixed Content**: Ensure `ASSET_URL` in `.env` matches your protocol (http vs https).

### Missing Images (404 or 403)
-   Ensure the storage link exists: `php artisan storage:link`.
-   Images uploaded before 3.1.4 on Laravel 11+ sit in `storage/app/private/media`: move them to
    `storage/app/public/media` (see [Media](12-media.md#upgrading-from-313-or-earlier)).
-   Check `HASHTAGCMS_MEDIA_DISK` and `media.http_path`.

## Runtime Issues
### "Module not found" or Blank Space
-   **Database**: Check if the module exists in the `modules` table and is assigned to the current Category/Hook.
-   **View File**: Ensure the view file (e.g., `featured.blade.php`) exists in your **active theme** folder (`resources/views/vendor/hashtagcms/fe/{theme}/` once published).

### "Attempted to lazy load [relation] on model [HashtagCms\...]"
The lazy-loading guard found an N+1 query on a HashtagCMS model; it throws only in `local` and `testing`. If your code
reads that relation, eager load it (`with('relation')`). To silence it while you look, set
`HASHTAGCMS_LAZY_LOADING_ACTION=log`. See [Performance](28-performance.md#lazy-loading-guard).

### "404 on API" or "Site Not Found"
-   **Site Domain**: A page request finds its site by the site's **Domain** (Admin > Sites; port and a leading `www.`
    don't count), then by the `domains` map in `config/hashtagcms.php`, then by `CONTEXT`; an install with one site
    always serves it. "No site matches this domain (host)" means none of these matched: set the site's Domain, or map
    the host in `domains`.
-   **API**: API calls name the site with `site` or `x-site` (its context), and `load-data` also needs `lang`,
    `platform` and `category`.

## Permissions & Server
### "Permission Denied" (Logs/Storage)
The web server needs write access to `storage` and `bootstrap/cache`.
```bash
chmod -R 775 storage bootstrap/cache
chown -R www-data:www-data storage bootstrap/cache
```

### "Unable to create module" (Backend)
When using the CMS Module Builder, the server writes files.
Ensure write access to `app/Http/Controllers/Admin` and `app/Models`.

## The "Nuclear Option"
If nothing makes sense, clear all caches:
```bash
php artisan cache:clear
php artisan config:clear
php artisan route:clear
php artisan view:clear
php artisan clear-compiled
composer dump-autoload
```
