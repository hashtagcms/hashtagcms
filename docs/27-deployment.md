# Deployment Guide

Deploying HashtagCMS is similar to deploying a standard Laravel application.

## Server Requirements
-   PHP 8.3+
-   Extensions: BCMath, Ctype, Fileinfo, JSON, Mbstring, OpenSSL, PDO (with the driver for your database), Tokenizer, XML.
-   MySQL 5.7+, MariaDB 10.3+, PostgreSQL or SQLite

## Steps

### 1. Code Deploy
Clone your repository to the server.

### 2. Dependencies
```bash
composer install --optimize-autoloader --no-dev
npm ci
npm run build
```

### 3. Permissions
Ensure `storage` and `bootstrap/cache` are writable.
```bash
chmod -R 775 storage bootstrap/cache
```
Uploaded images are served through the `public/storage` link. The installer makes it; on a new server or after a
deploy that replaces `public/`, run `php artisan storage:link`.

### 4. Configuration
Create `.env` (copy from `.env.example`).
**Critical**: Set `APP_ENV=production` and `APP_DEBUG=false`.

### 5. Database
First deploy (empty database):
```bash
php artisan cms:install --admin-email=you@example.com
```
Later deploys:
```bash
php artisan migrate --force
php artisan cms:packages-register   # only when you added a package
php artisan cms:version-bump        # new ?v= so browsers fetch the new CSS and JS
```
*Note: Do not re-run `cms:install` on a live site: a fresh install deletes all data. Once installed, the browser
installer is closed. To remove its routes altogether, call `HashtagCms::disableInstallation()` in your
`AppServiceProvider`.*

### 6. Caching
Enable Laravel optimizations.
```bash
php artisan config:cache
php artisan route:cache
php artisan view:cache
```

### 7. Production settings
-   **Mail**: set up SMTP (`MAIL_*`) so password reset links are sent. Without it, `HASHTAGCMS_MAIL_FALLBACK=mail` uses
    PHP's `mail()` and never writes reset links into the log.
-   **Lazy-loading guard**: in production it only logs (`HASHTAGCMS_LAZY_LOADING_ACTION=auto`); check the log for
    "HashtagCMS lazy loading" lines after a release.
-   **Cache**: use Redis (`CACHE_STORE=redis`) to list and clear API cache keys by site.

## SSL configuration
HashtagCMS forces HTTPS if `APP_URL` starts with `https://`. Ensure your Nginx/Apache config handles the SSL header forwarding correctly.
