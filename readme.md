# HashtagCMS

[![Latest Version on Packagist](https://img.shields.io/packagist/v/hashtagcms/hashtagcms.svg?style=flat-square)](https://packagist.org/packages/hashtagcms/hashtagcms)
[![Total Downloads](https://img.shields.io/packagist/dt/hashtagcms/hashtagcms.svg?style=flat-square)](https://packagist.org/packages/hashtagcms/hashtagcms)
[![License](https://img.shields.io/packagist/l/hashtagcms/hashtagcms.svg?style=flat-square)](https://packagist.org/packages/hashtagcms/hashtagcms)

HashtagCMS is a production-ready, API-first content management platform built on Laravel. It supports headless, bundled, and hybrid architectures, allowing organizations to manage multiple sites, platforms, and languages from a single centralized admin panel. Designed for scalability, performance, and long-term flexibility, HashtagCMS gives engineering teams full architectural control while enabling business teams to move faster with confidence.

## Key Features

-   **Multi-Tenancy**: Manage multiple sites from one admin panel.
-   **Headless Ready**: Robust API for consuming content on React/Vue/Mobile.
-   **Everything is a Module**: drag-and-drop module placement for any part of the page.
-   **Smart Queries**: Fetch data from SQL using JSON configuration (no code needed).
-   **Menu Manager**: make the header, footer and other menus of each site in the admin, for your themes and over the API.
-   **Category Properties**: give categories your own name and value properties, per site and platform.
-   **Extensible Admin**: Flexible view resolution supporting custom packages and theme overrides.
-   **Extended features** (separate `hashtagcms-extended` package): MongoDB, SSO and Figma integration. Everything in this repository is free under MIT. See [docs/18](docs/18-feature-guide.md).

### Modular Admin Architecture
HashtagCMS supports a fully modular admin panel. You can easily integrate external packages (like HashtagCMS Extended) or override standard CRUD views directly from the database configuration, enabling seamless upgrades and customization.

### HashtagCMS ecosystem
HashtagCMS is a part of HashtagCMS ecosystem. How we have structured the ecosystem is shown below.

![HashtagCMS Ecosystem](./docs/img/hashtagcms-ecosystem-v2.png)



## Documentation

We have comprehensive documentation available in the `docs/` directory.

-   [**Start Here: Documentation Index**](docs/00-index.md)
-   [Installation Guide](docs/02-installation.md)
-   [Quick Start](docs/03-quick-start.md)
-   [API Reference](docs/13-api-headless.md)
-   [Feature List](docs/features.md)

## Installation

Requirements: PHP 8.3+ (8.4+ for the `create-app` starter kit), Laravel 13, Composer, and a database: MySQL 5.7+,
MariaDB 10.3+, PostgreSQL or SQLite.

### 1. Get the code

```bash
composer create-project hashtagcms/create-app my-site
cd my-site
```

Or add it to a Laravel app you already have:

```bash
composer require hashtagcms/hashtagcms
```

### 2. Point it at a database

Open `.env`, set `APP_URL` to the address you will open the site at, and fill in the database:

```bash
DB_CONNECTION=mysql      # or mariadb, pgsql, sqlite
DB_HOST=127.0.0.1
DB_PORT=3306
DB_DATABASE=hashtagcms
DB_USERNAME=root
DB_PASSWORD=
```

### 3. Install, from the terminal or the browser

Either way does the whole install. Pick one.

**Terminal:**

```bash
php artisan cms:install --admin-email=you@example.com --admin-password='Choose-a-strong-one1!'
```

This creates the tables, loads the default site and languages, publishes the assets, makes the `public/storage` link
for uploads and creates your admin.
Leave out `--admin-password` and a random one is printed once. Other options: `--admin-name`, `--site-name`,
`--site-title`, `--site-domain` (default: the `APP_URL` address), `--langs=en,fr`. See
[docs/22](docs/22-console-commands.md#cmsinstall).

**Browser:** start the app and open `http://<APP_URL>/install`. The wizard creates the tables, loads the data,
publishes the assets, and then asks for the site name, title, domain and your admin account.

You can also mix them: plain `php artisan cms:install` (no `--admin-email`) does everything except the admin and site
details, and tells you to finish at `/install`.

Once the admin exists the browser installer closes itself: `/install` redirects to the site. There are no default
credentials; you sign in with the admin you created.

Only the first browser that opens `/install` can finish it; anyone else sees "Installation in progress". If that
browser is gone, `php artisan cms:install-unlock` frees the installer (an unused claim also lapses after 30 minutes).

Both ways also switch `app/Models/User.php` to extend `HashtagCms\User` when it is Laravel's stock model, and comment
out Laravel's welcome route in `routes/web.php`, since HashtagCMS serves `/`. When a file is customised or cannot be
written, the install still finishes and its last step (the end of `cms:install`, or the browser installer's last page)
says what to do by hand: replace `use Illuminate\Foundation\Auth\User as Authenticatable;` with
`use HashtagCms\User as Authenticatable;`, and comment out the `view('welcome')` route.

### 4. Open it

-   **Site**: `http://<APP_URL>/`
-   **Admin**: `http://<APP_URL>/admin`

The full guide is [docs/02-installation.md](docs/02-installation.md).

## Updating

```bash
composer update hashtagcms/hashtagcms
php artisan cms:upgrade-check
```

`cms:upgrade-check` lists what your app still has to do for the new version (migrations, admin assets, storage link),
with the command for each. It changes nothing. Read the **Upgrading** part of each version you skip in the
[changelog](changelog.md) first.

## Testing

From an app that has HashtagCMS installed:

```bash
php artisan test vendor/hashtagcms/hashtagcms/tests/Unit vendor/hashtagcms/hashtagcms/tests/Feature  # SQLite
php artisan cms:test-adminpanel --no-dusk   # admin panel HTTP tests
php artisan cms:test-adminpanel             # browser tests (Chrome, separate SQLite file)
```

The one-time setup and the details are in [docs/testing.md](docs/testing.md).

## Contributing

Contributions are welcome! Please see [contributing.md](contributing.md) for details.

## Changelog 
- [Changelog](changelog.md)

## License  

HashtagCMS is open-source software licensed under the [MIT license](https://opensource.org/licenses/MIT). The Java
edition ([hashtagcms-java](https://github.com/hashtagcms/hashtagcms-java)) is licensed under Apache 2.0. Optional
extras (MongoDB, SSO, Figma) are in the separate `hashtagcms-extended` package.
