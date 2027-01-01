# Installation Guide

This guide will walk you through installing HashtagCMS step by step.

## Prerequisites

Before installing HashtagCMS, ensure your system meets these requirements:

### System Requirements

- **PHP**: 8.3 or higher (8.4 or higher for the `create-app` starter kit)
- **Database**: MySQL 5.7+, MariaDB 10.3+, PostgreSQL, or SQLite (one file, no server: fine for a demo or a small site)
- **Web Server**: Apache or Nginx
- **Composer**: Latest version
- **Node.js**: 22.22.3+ or 24.15+ (only to rebuild the assets - optional)
- **NPM**: 8+ (for asset compilation - optional)

### PHP Extensions Required

- OpenSSL
- PDO
- Mbstring
- Tokenizer
- XML
- Ctype
- JSON
- BCMath
- Fileinfo
- The PDO driver for your database: `pdo_mysql`, `pdo_pgsql` or `pdo_sqlite`

## Installation Steps

### Fastest: the starter kit (hashtagcms/create-app)

[hashtagcms/create-app](https://github.com/hashtagcms/create-app) is a Laravel app with HashtagCMS already added:

```bash
composer create-project hashtagcms/create-app my-site
cd my-site
```

Set the database in `.env` (`mysql`, `mariadb`, `pgsql` or `sqlite`, as in step 3). Its `.env.example` is set up for
the bundled Docker setup (`DB_HOST=db`), so change the host when your database runs elsewhere. Then install:

```bash
php artisan cms:install --admin-email=you@example.com
```

Or leave out `--admin-email` and finish at `/install` (see step 6).

The kit already has `app/Models/User.php` extending `HashtagCms\User`, the Laravel welcome route turned off and the
admin assets published, so you can skip steps 1, 2, 4 and 5.

**With Docker:**

```bash
git clone https://github.com/hashtagcms/create-app.git my-site && cd my-site && cp .env.example .env && ./cms build
```

Then run `./cms artisan cms:install --admin-email=you@example.com`, or open `http://localhost:8081/install`.

The steps below are for adding HashtagCMS to a Laravel app you already have, or to a fresh one.

### Step 1: Create a New Laravel Project

```bash
composer create-project laravel/laravel mysite
cd mysite
```

### Step 2: Install HashtagCMS Package

```bash
composer require hashtagcms/hashtagcms
```

### Step 3: Configure Environment

Open the `.env` file and configure your application:

```env
APP_NAME="My HashtagCMS Site"
APP_ENV=local
APP_KEY=
APP_DEBUG=true
APP_URL=http://localhost:8081

# Database: mysql, mariadb, pgsql or sqlite
DB_CONNECTION=mysql
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=your_database_name
DB_USERNAME=your_database_username
DB_PASSWORD=your_database_password

# Optional: the site this install serves when the domain is not mapped to one (the site's "context")
CONTEXT=hashtagcms
```

For SQLite, set `DB_CONNECTION=sqlite` and `DB_DATABASE` to the full path of the file (create an empty file first),
and leave the host, port, user and password out.

### Step 4: Update User Model (usually automatic)

Both install ways in step 6 make this change for you when `app/Models/User.php` is Laravel's stock model. Do it by
hand only if yours is customised: open `app/Models/User.php` and make the following changes:

**Remove or comment out:**
```php
// use Illuminate\Foundation\Auth\User as Authenticatable;
```

**Add:**
```php
use HashtagCms\User as Authenticatable;
```

Your User model should look like this:

```php
<?php

namespace App\Models;

// use Illuminate\Foundation\Auth\User as Authenticatable;
use HashtagCms\User as Authenticatable;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Notifications\Notifiable;

class User extends Authenticatable
{
    use HasFactory, Notifiable;

    protected $fillable = [
        'name',
        'email',
        'password',
    ];

    protected $hidden = [
        'password',
        'remember_token',
    ];

    protected function casts(): array
    {
        return [
            'email_verified_at' => 'datetime',
            'password' => 'hashed',
        ];
    }
}
```

### Step 5: Update Routes (usually automatic)

Both install ways in step 6 comment out Laravel's stock welcome route for you, and leave a `routes/web.php` you have
changed alone. If the file is customised or cannot be written, the install still finishes and tells you at the end;
then open `routes/web.php` and comment out the default welcome route:

```php
/*
Route::get('/', function () {
    return view('welcome');
});
*/
```

### Step 6: Install, from the terminal or the browser

Either way does the whole install. Pick one.

**From the terminal:**

```bash
php artisan cms:install --admin-email=you@example.com --admin-password='Choose-a-strong-one1!'
```

This creates the tables, loads the default site, languages and admin modules, runs package migrations, publishes the
assets and views, makes the `public/storage` link for uploads, creates your admin and marks the site installed. Leave out `--admin-password` and a random password
is printed once. More options: `--admin-name`, `--site-name` (default `APP_NAME`), `--site-title`, `--site-domain`
(default: the `APP_URL` address), `--site-context` (default: a new UUID), `--langs=en,fr`. If the tables already have
data, the command asks before a fresh install.

**From the browser:** start the app and open:

```
http://your-app-url/install
```

The wizard creates the tables, loads the data, publishes the assets, then asks for:
1. Site name, title, domain and context
2. Your admin's name, e-mail and password

**Both:** plain `php artisan cms:install` (no `--admin-email`) does everything except the site details and the admin,
and tells you to finish at `/install`. Running `cms:install --admin-email=...` later finishes it from the terminal
instead.

> **The installer closes itself**: once the install is finished (`site_props.site_installed = 1`; the installer also
> stays closed if that row is deleted, while a site and a real admin exist), `GET /install`
> redirects to `/` and every other installer endpoint (`/install/status`, `/install/migrate`, `/install/seed`,
> `/install/publish`, `/install/save`) answers `403`. Before migrations run, installer requests use the `file` session
> driver when `SESSION_DRIVER=database`, so CSRF works on an empty database.
>
> **First browser owns the install (`EnsureInstallClaim`)**: the browser that opens `/install` first gets a claim
> cookie, and every installer step needs it. Anyone who opens `/install` later sees "Installation in progress" (423).
> The claim lapses after 30 idle minutes (`HTCMS_INSTALLER_CLAIM_MINUTES`); `php artisan cms:install-unlock` frees it
> at once, for example when the first browser was closed.
>
> To remove the browser installer altogether (for example on servers installed from the terminal), call
> `HashtagCms::disableInstallation()` in your `AppServiceProvider`.

#### Install tracking

To count installs, the browser installer sends two events to the makers of HashtagCMS:

| Event | When | What it has | Sent to |
| :--- | :--- | :--- | :--- |
| Installer Opened | `/install` opens (once per browser tab) | The edition (`php`) and version of HashtagCMS | Amplitude |
| Site Installed | The install finishes | The site's address (such as `https://example.com`), whether that is a local address, the Site Name unless it is still "Hashtag CMS", and the edition (`php`) and version of HashtagCMS | Amplitude and Google Analytics |

Nothing else from the form is sent: not the title, nor your name, e-mail or password. Clicks and forms are not recorded, and there is no
session recording. Google's script is loaded only after the install finishes; like on any page that uses it, it sets
its own cookies and sees the browser and its approximate location. `php artisan cms:install` sends nothing.

To turn it off, add this to `.env` before you open `/install`:

```ini
HASHTAGCMS_INSTALL_TRACKING=false
```

### Step 7: Access Admin Panel

```
http://your-app-url/admin
```

There are no default credentials. Sign in with the admin e-mail and password you chose in step 6. To change a
password later, use **Admin > Authors**.

## Post-Installation Steps

### 1. Publish Additional Assets (Optional)

If you need to customize views or assets:

```bash
# Publish frontend views
php artisan vendor:publish --tag=hashtagcms.views.frontend

# Publish admin views
php artisan vendor:publish --tag=hashtagcms.views.admincommon

# Publish all assets
php artisan vendor:publish --tag=hashtagcms.assets

# Publish configuration files
php artisan vendor:publish --tag=hashtagcms.config
```

### 2. Storage Link (usually automatic)

Both installers make the `public/storage` link to `storage/app/public`, which serves uploaded images at
`/storage/media`. If the install's last step says it could not (some hosts do not allow symlinks), run:

```bash
php artisan storage:link
```

Uploads go to the `public` disk unless you set `HASHTAGCMS_MEDIA_DISK` (for example `s3`); see [Media](12-media.md).

### 3. Set Permissions

Ensure these directories are writable:

```bash
chmod -R 775 storage
chmod -R 775 bootstrap/cache
```

### 4. Configure Web Server

#### Apache

Point the document root at the app's `public` folder; Laravel's `public/.htaccess` does the rewriting (enable
`mod_rewrite`). Only if you cannot change the document root, add this `.htaccess` in the project root:

```apache
<IfModule mod_rewrite.c>
    RewriteEngine On
    RewriteRule ^(.*)$ public/$1 [L]
</IfModule>
```

#### Nginx

Add this to your Nginx configuration:

```nginx
server {
    listen 80;
    server_name your-domain.com;
    root /path/to/your/project/public;

    add_header X-Frame-Options "SAMEORIGIN";
    add_header X-Content-Type-Options "nosniff";

    index index.php;

    charset utf-8;

    location / {
        try_files $uri $uri/ /index.php?$query_string;
    }

    location = /favicon.ico { access_log off; log_not_found off; }
    location = /robots.txt  { access_log off; log_not_found off; }

    error_page 404 /index.php;

    location ~ \.php$ {
        fastcgi_pass unix:/var/run/php/php8.4-fpm.sock;   # your PHP-FPM version
        fastcgi_param SCRIPT_FILENAME $realpath_root$fastcgi_script_name;
        include fastcgi_params;
    }

    location ~ /\.(?!well-known).* {
        deny all;
    }
}
```

### 5. Compile Assets (Optional)

If you plan to modify frontend assets:

```bash
npm install
npm run dev
```

For production:

```bash
npm run build
```

## Extended Features (optional, separate package)

Everything in this repository is free and open source (MIT). MongoDB support, SSO and the Figma integration come
with the separate `hashtagcms-extended` package; its own README has the steps and settings. See also the
[Feature Guide](18-feature-guide.md).

## Verification

### Check Installation

1. **Frontend**: Visit `http://your-app-url/`
2. **Admin Panel**: Visit `http://your-app-url/admin`
3. **API Health**: Visit `http://your-app-url/api/hashtagcms/health-check`

### Test Database Connection

```bash
php artisan tinker
```

Then run:
```php
DB::connection()->getPdo();
\HashtagCms\Models\Site::first();
```

### Check Version

```bash
php artisan cms:version
```

## Troubleshooting

### Database Connection Error

**Error**: "Could not connect to database"

**Solution**:
1. Verify database credentials in `.env`
2. Ensure database exists
3. Check database server is running
4. Verify PHP PDO extension is installed

### Permission Denied

**Error**: "Permission denied" when accessing files

**Solution**:
```bash
sudo chown -R www-data:www-data storage bootstrap/cache
sudo chmod -R 775 storage bootstrap/cache
```

### 404 on All Routes

**Error**: All routes return 404

**Solution**:
1. Check `.htaccess` file exists in public directory
2. Enable `mod_rewrite` for Apache
3. Clear route cache: `php artisan route:clear`
4. Clear config cache: `php artisan config:clear`

### Assets Not Loading

**Error**: CSS/JS files not loading

**Solution**:
1. Publish assets: `php artisan vendor:publish --tag=hashtagcms.assets`
2. Check `APP_URL` in `.env` matches your actual URL
3. Clear browser cache (or run `php artisan cms:version-bump`)
4. For uploaded images that answer 403: `php artisan storage:link`

### "Installation in progress" on /install

Another browser opened `/install` first. Finish there, or run `php artisan cms:install-unlock` and open `/install`
again.

### Installation Already Exists

**Error**: "Site is already configured"

**Solution**:
Run `php artisan cms:install` and answer `y` when it asks for a fresh install. **This deletes all data.** It runs
the core migrations, the seed and then the package migrations in the right order, which a plain `migrate:fresh` and
`db:seed` do not.

## Upgrading

After `composer update`, run `php artisan cms:upgrade-check`: it lists what your app still has to do (migrations,
admin assets, admin-ui-kit, asset version, storage link), each with the command to run.

Read the **Upgrading** notes of each version in the [changelog](../changelog.md). For 3.1.4: run
`php artisan migrate`, and on Laravel 11+ move images uploaded earlier from `storage/app/private/media` to
`storage/app/public/media`.

## Next Steps

- [Guides](guides/README.md) - Three 10-minute walkthroughs
- [Quick Start Guide](03-quick-start.md) - Get started with basic operations
- [Configuration](26-configuration.md) - Learn about configuration options
- [Architecture Overview](04-architecture.md) - Understand the system architecture

## Additional Resources

- **Installation Video**: Coming soon
- **Docker Setup**: See Docker documentation
- **Cloud Deployment**: See [Deployment Guide](27-deployment.md)

## Getting Help

If you encounter issues during installation:

1. Check [Troubleshooting](29-troubleshooting.md)
2. Review [FAQ](33-faq.md)
3. Check GitHub issues: https://github.com/hashtagcms/hashtagcms/issues
4. Contact support: hashtagcms.org@gmail.com
