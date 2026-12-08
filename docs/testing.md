# Testing HashtagCMS

HashtagCMS ships with a built-in test runner that handles all setup and prerequisite checks for you.

## Quick Start

```bash
# Every unit and feature test of the package, on SQLite (your real database is never touched)
php artisan test vendor/hashtagcms/hashtagcms/tests/Unit vendor/hashtagcms/hashtagcms/tests/Feature

# The admin panel HTTP tests only (group "adminpanel")
php artisan cms:test-adminpanel --no-dusk

# Browser tests with screenshots (Chrome, on a separate SQLite file)
php artisan cms:test-adminpanel
```

---

## Test Types

| Test Type | Database | Runner | What it tests |
|-----------|----------|--------|---------------|
| Unit / Feature | **SQLite** (forced by the TestCase) | `php artisan test ...tests/Unit ...tests/Feature` | Helpers, controllers, RBAC, API, installer, security |
| Admin HTTP | **SQLite** | `cms:test-adminpanel --no-dusk` | Every admin page over HTTP (group `adminpanel`) |
| Browser (Dusk) | **SQLite**, from `.env.dusk.local` | `cms:test-adminpanel` (the default) | Admin panel UI in Chrome, screenshots |

> **Your database is never touched.** The feature TestCase forces SQLite before the app boots, and the browser runner
> refuses to start unless `.env.dusk.local` names a SQLite file that is not your app's database.

---

## Setup (one-time)

### 1. Add test suites to `phpunit.xml`

```xml
<testsuites>
    <!-- your existing suites -->
    <testsuite name="HashtagCms-Unit">
        <directory suffix=".php">vendor/hashtagcms/hashtagcms/tests/Unit</directory>
    </testsuite>
    <testsuite name="HashtagCms-Feature">
        <directory suffix=".php">vendor/hashtagcms/hashtagcms/tests/Feature</directory>
    </testsuite>
</testsuites>
```

### 2. Add the test namespace to `composer.json`

```json
"autoload-dev": {
    "psr-4": {
        "Tests\\": "tests/",
        "HashtagCms\\Tests\\": "vendor/hashtagcms/hashtagcms/tests/"
    }
}
```

Then run `composer dump-autoload`.

### 3. Force SQLite in `phpunit.xml`

This is **critical** — without `force="true"`, PHPUnit won't override your `.env` MySQL settings:

```xml
<php>
    <env name="DB_CONNECTION" value="sqlite" force="true"/>
    <env name="DB_DATABASE" value="database/testing.sqlite" force="true"/>
    <env name="SESSION_DRIVER" value="array" force="true"/>
</php>
```

### 4. Install Dusk (for browser tests only)

```bash
composer require --dev laravel/dusk
php artisan dusk:install
php artisan dusk:chrome-driver
```

---

## Running Unit & Feature Tests

```bash
# All of them
php artisan test vendor/hashtagcms/hashtagcms/tests/Unit vendor/hashtagcms/hashtagcms/tests/Feature

# One test or class
php artisan test vendor/hashtagcms/hashtagcms/tests/Feature --filter=InstallClaimTest

# The admin panel HTTP tests, through the CMS runner
php artisan cms:test-adminpanel --no-dusk --testdox
```

`cms:test-adminpanel --no-dusk` runs `php artisan test vendor/hashtagcms/hashtagcms --group=adminpanel` (change the
group with `--group=`, narrow it with `--filter=`).

---

## Running Browser (Dusk) Tests

`php artisan cms:test-adminpanel` (with no `--no-dusk`) opens a real Chrome, signs in, visits every admin page and
takes screenshots. Before it starts it:

1. Checks that the app answers at `APP_URL` (start it with `php artisan serve` first).
2. Needs `.env.dusk.local`, with `DB_CONNECTION=sqlite` and a `DB_DATABASE` file of its own. It refuses MySQL,
   PostgreSQL and SQL Server, and a file that is also your app's database. A good one:
   ```env
   APP_ENV=testing
   DB_CONNECTION=sqlite
   DB_DATABASE=/absolute/path/to/dusk.sqlite
   CACHE_STORE=array
   SESSION_DRIVER=file
   QUEUE_CONNECTION=sync
   ```
3. Copies `APP_URL` into it, creates (or, if you agree, wipes) the SQLite file, runs `migrate:fresh` and the seed on it,
   restarts the server on that environment, then runs `php artisan dusk vendor/hashtagcms/hashtagcms/tests/Browser`.

`--filter=` narrows the Dusk run. Laravel Dusk and ChromeDriver must be installed (step 4 above).

### Screenshot Report

After browser tests complete, an HTML report is generated at:
```
tests/Browser/screenshots/report.html
```

Open it in your browser to see side-by-side screenshots of every admin controller in both grid and table layouts.

---

## Test Architecture

```
tests/
├── Unit/          # Helpers, asset versions (SQLite)
├── Feature/       # Admin, RBAC, API, installer, security, multi-site... (SQLite)
├── Fixtures/      # Sample packages used by the install-order tests
└── Browser/
    └── AdminPanelDuskTest.php      # Visual admin tests (Chrome, .env.dusk.local SQLite)
```

### Base classes

| Class | Extends | Database | Purpose |
|-------|---------|----------|---------|
| `HashtagCms\Testing\TestCase` | `Tests\TestCase` | SQLite (forced) | Unit/Feature tests |
| `HashtagCms\Testing\DuskTestCase` | `Laravel\Dusk\TestCase` | the `.env.dusk.local` SQLite | Browser tests |

### How your database is protected

1. `TestCase::ensureSqliteConnection()` runs **before** `parent::setUp()`, setting `DB_CONNECTION=sqlite` via `putenv()`, `$_ENV`, and `$_SERVER`
2. This happens before Laravel boots, so `DatabaseMigrations` never sees your real database
3. If `phpunit.xml` doesn't set SQLite, the TestCase auto-creates a temp SQLite file as a safety net
4. The browser runner works only on the SQLite file in `.env.dusk.local`, and stops if that file is your app's database
