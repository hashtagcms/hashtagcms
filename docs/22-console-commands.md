# Console Commands Reference

HashtagCMS provides several artisan commands to help you manage your CMS installation.

## Available Commands

### Installation & Setup

#### cms:install

Install HashtagCMS. With `--admin-email` it finishes the whole install from the terminal; without it, finish at
`/install` in the browser.

**Usage**:
```bash
php artisan cms:install --admin-email=you@example.com --admin-password='Choose-a-strong-one1!'
php artisan cms:install            # then open /install for the site details and the admin
```

**What it does**:
- Runs the app's and core's migrations
- Seeds initial data (site 1, user 1, the core admin modules)
- Runs the packages' own migrations, which may need that data
- Fires `HashtagCms\Events\HashtagCmsInstalled`, so packages add their admin modules and permissions
- Publishes assets, frontend views and admin views
- Makes the `public/storage` link to `storage/app/public`, which serves uploaded images (as `storage:link` does). A
  link or folder already there is left alone; if the link cannot be made, the install still finishes and says so last
- Switches `app/Models/User.php` to `HashtagCms\User` when it is Laravel's stock model, and comments out Laravel's
  stock welcome route in `routes/web.php`. Either change is skipped for a customised or read-only file: the install
  still finishes, and the manual step is printed last
- With `--admin-email`: sets the admin (user 1), the site's name, title, domain and context, and marks the site
  installed, which closes the browser installer. On a site whose tables are in but which is not configured yet, it
  does only this step.

**Options**:

| Option | Default | Description |
|---|---|---|
| `--langs` | `en` | Languages to install, comma-separated (`en,fr`) |
| `--admin-email` | — | Finish the install here with this admin e-mail |
| `--admin-password` | random, printed once | At least 8 characters |
| `--admin-name` | `Admin` | The admin's name |
| `--site-name` | `APP_NAME` | Site name |
| `--site-title` | the site name | Site title |
| `--site-domain` | the `APP_URL` scheme, host and port (`http://example.com`), as the browser installer stores it | Site domain |
| `--site-context` | a new UUID | Site context |

**Interactive**: Asks before a fresh install when the site is already installed.

---

#### cms:install-unlock

Frees the browser installer. The browser that opens `/install` first owns it until the install finishes; if that browser is gone, run this so the next one to open `/install` gets it. An unused claim also lapses after 30 minutes (`HTCMS_INSTALLER_CLAIM_MINUTES`).

```bash
php artisan cms:install-unlock
```

---

#### cms:start

Starts Laravel's development server (`php artisan serve`) on the host and port in `APP_URL`, so the address you open is
the one your site was installed with.

```bash
# .env: APP_URL=http://localhost:9000
php artisan cms:start              # http://localhost:9000
```

- With no port in `APP_URL`, it uses 8000 and tells you to add it to `APP_URL`.
- If the port is taken, it stops and says so; it does not move to another port.
- The server has no HTTPS: for an `https://` `APP_URL`, open the `http://` address it prints.
- After changing `APP_URL`, stop it (Ctrl+C) and start it again.

For local development only. On a live server use Nginx or Apache, see [Deployment](27-deployment.md).

---

#### cms:packages-register

For a package added to a site that is already installed: runs the pending package migrations and fires `HashtagCmsInstalled`, so the package adds its admin modules and permissions as it would during `cms:install`.

```bash
composer require vendor/your-package
php artisan cms:packages-register
```

---

#### cms:version

Display the current HashtagCMS version.

**Usage**:
```bash
php artisan cms:version
```

**Output**:
```
Hashtag CMS version: 3.1.4
```

---

#### cms:version-bump

Bump the asset versions added to CSS, JS and image addresses as `?v=`, so browsers and CDNs fetch the
new files after a release. It writes the new value to `.env`, re-caches the config if it was cached,
and clears the cached load-data API responses.

| Key | Used by |
| :--- | :--- |
| `FE_RESOURCE_VERSION` (`hashtagcms.fe_resource_version`) | `%{version}%` in theme/category header and footer, `htcms_get_css_resource()`, `htcms_get_js_resource()`, `htcms_get_image_resource()`, `htcms_get_resource()` |
| `BE_RESOURCE_VERSION` (`hashtagcmsadmin.cmsInfo.version`) | `htcms_admin_asset()` in the admin panel |

**Usage**:
```bash
php artisan cms:version-bump              # both, set to the current date and time (ddMMyyyyHHmm)
php artisan cms:version-bump --fe         # only the frontend
php artisan cms:version-bump --be         # only the admin panel
php artisan cms:version-bump --set=3.1.2  # a value of your own
php artisan cms:version-bump --show       # print the current values, change nothing
```

Restart a long-lived server (Octane, queue workers) afterwards.

---

#### cms:upgrade-check

Run it after `composer update` brought a new HashtagCMS. It lists what your app still has to do, each with the
command that does it, and changes nothing:

| Check | Fix it shows |
| :--- | :--- |
| HashtagCMS migrations that have not run | `php artisan migrate` |
| Admin assets: your copy in `public/assets/hashtagcms/be` differs from the package (skipped when your app builds the admin itself) | `cp -R vendor/hashtagcms/hashtagcms/public/assets/be/. public/assets/hashtagcms/be/` |
| Installer assets (`public/assets/hashtagcms/installer`) | the same copy for `installer` |
| `@hashtagcms/admin-ui-kit` in your app's `package.json` is older than the package's | `npm install @hashtagcms/admin-ui-kit@<version> && npm run build` |
| `BE_RESOURCE_VERSION` is older than the package's default, so browsers keep the old admin script | `php artisan cms:version-bump --be` |
| `public/storage` is missing | `php artisan storage:link` |
| Admin views you published to `resources/views/vendor/hashtagcms/be` differ from the package | a warning only: they may hold your own edits |

**Usage**:
```bash
php artisan cms:upgrade-check          # ✓ / ✗ per check, with the command to run
php artisan cms:upgrade-check --json   # the same as JSON (for CI)
```

The exit code is 1 when something must be done (warnings alone don't fail). Hard-reload the admin page afterwards.

---

## Code Generation

### cms:module _(Interactive Wizard)_

The recommended way to create a new admin panel module end-to-end.

**Usage**:
```bash
php artisan cms:module
```

**What it does (interactive prompts)**:

| Prompt | Example answer |
|---|---|
| Generate scaffolding files? | Yes |
| Module name | `BlogPost` |
| Sub-title / description | `Manage Blog Posts` |
| Admin URL path (controller mapping) | `blog-posts` |
| Parent module | Root Level |
| Sidebar icon | `fa fa-pencil` |
| Listing template | `common/listing` |
| Editor template | `addedit` |
| Main database table | `blog_posts` |
| Relations (repeat until done) | `lang → hasMany → BlogPostLang` [LangScope?] |

**What gets generated automatically**:

- **Controller** — `app/Http/Controllers/Admin/BlogPostController.php`
  - `$dataFields` auto-derived from table (dot-notation for relations: `lang.name`, `zone.name`)
  - `$dataWith` auto-derived from `_id` columns + lang relation
  - `$bindDataWithAddEdit` for all `_id` foreign key dropdowns
  - `store()` with validation rules, `$saveData` assignments, lang block, correct save method
  - Related model `use` statements resolved (app namespace first, then `HashtagCMS\Models` fallback)

- **Model** — `app/Models/BlogPost.php`
  - Relationship methods (`lang()`, `zone()`, etc.)
  - `LangScope` boot method if the relation has `isLanguage = true`
  - Related models created recursively if they don't exist yet

- **Validator** — `app/Http/Requests/BlogPostControllerRequest.php`
  - Rules auto-derived from DB column types

- **View** — `resources/views/be/modern/blog-post/addedit.blade.php`
  - Tailwind card layout
  - Form fields generated from DB schema (text, textarea, select, checkbox, date, number)
  - Dropdowns for `_id` FK columns
  - Lang fields section if lang table exists

- **Database record** — module entry saved to `cms_modules`

**Summary table shown before saving**:
```
+--------------------+-------------------------------+
| Field              | Value                         |
+--------------------+-------------------------------+
| Module Name        | BlogPost                      |
| Sub-Title          | Manage Blog Posts             |
| Controller Mapping | blog-posts                    |
| Parent             | Root Level                    |
| Icon CSS           | fa fa-pencil                  |
| Listing Template   | common/listing                |
| Editor Template    | addedit                       |
| Main Data Source   | BlogPost                      |
| Relations          | lang (hasMany) [LangScope ✓]  |
| Generate Files     | Yes                           |
+--------------------+-------------------------------+
```

---

### cms:controller

Generate a module admin controller.

**Usage**:
```bash
php artisan cms:controller {name} {dataFields?} {dataSource?} {dataWith?}
```

| Argument | Meaning |
|---|---|
| `name` | The controller name, e.g. `Country` |
| `dataFields` | The listing columns, comma separated (`id,name`), or `*` to derive them from the live table |
| `dataSource` | The model to read from (default: the controller name) |
| `dataWith` | Relations to load with the listing, or `null` for none |

Leave an optional argument out and the command asks for it (or uses the default when it runs without a terminal).
The signature also accepts `actionFields` and `bindDataWithAddEdit` after these, but they are not used yet: the
add/edit dropdown data is generated from the table's `*_id` columns.

**Example**:
```bash
php artisan cms:controller Country '*' Country null
```

When `dataFields` is `*`, all field declarations are auto-derived from the live DB table schema.

**Generated Files**: `app/Http/Controllers/Admin/CountryController.php` and its form,
`resources/views/vendor/hashtagcms/be/modern/country/addedit.blade.php`

---

### cms:model

Generate a module Eloquent model with optional relationship methods.

**Usage**:
```bash
php artisan cms:model {name} {methods?}
```

The `methods` argument is a `~`-separated list of comma-separated tuples:
```
alias,relationType,ModelName,langScopeFlag~alias2,relationType2,ModelName2,0
```

**Example**:
```bash
# Country model with lang (hasMany, LangScope) and zone (belongsTo, no LangScope)
php artisan cms:model Country "lang,hasMany,CountryLang,1~zone,belongsTo,Zone,0"
```

**Generated File**: `app/Models/Country.php`

If the related model (e.g. `CountryLang`) doesn't already exist, it is auto-created recursively. If `langScopeFlag = 1`, the related model gets a `LangScope` boot method.

---

### cms:validator

Generate a `FormRequest` validator class with rules auto-derived from the DB table schema.

**Usage**:
```bash
php artisan cms:validator {name} {validatorName?}
```

**Example**:
```bash
php artisan cms:validator Country CountryControllerRequest
```

**Generated File**: `app/Http/Requests/Admin/CountryControllerRequest.php` (without `validatorName`, the class is
`{Name}Request`, e.g. `CountryRequest`)

Rules are derived from column types (e.g. `varchar(65)` → `max:65|string`, `tinyint(1)` → `boolean`, `_id` → `numeric`).

---

### cms:validation

Discover and output validation rules for a specific table without generating a file. Implemented in `CmsValidatorCommand.php`.

**Usage**:
```bash
php artisan cms:validation {name?}
```

**Example**:
```bash
php artisan cms:validation blog_posts
```

**Output**:
Outputs a formatted string of validation rules derived from the live DB table schema (and its lang table, if it exists), ready to copy into a controller or `FormRequest`.

```
["name" => "required|max:255|string", "is_active" => "nullable|integer", ...]
```

> **Note**: If no table name is provided, the command will interactively ask for one.

---

### cms:register-modules-from-view-folder

Scan a theme directory and register all Blade template files as Frontend Modules in the database. Useful when adding a new theme with many views.

**Usage**:
```bash
php artisan cms:register-modules-from-view-folder {--path=} {--site_id=1}
```

**Interactive Prompts**:
- Theme folder name (under `views/vendor/hashtagcms/fe/`) — default: `sapphire`
- Site ID — default: `1`

**What it does**:
- Recursively scans all `.blade.php` files in the specified theme folder
- Skips folders: `auth`, `_layout_`, `_services_`, `example`
- For each file, derives and creates a `Module` database record:
  - **`alias`** — `MODULE_` prefix + uppercase path with `/` and `-` replaced by `_`
    - e.g. `home/hero.blade.php` → `MODULE_HOME_HERO`
  - **`name`** — Title-cased from path separators
    - e.g. `home/hero.blade.php` → `Home Hero`
  - **`view_name`** — Relative path without `.blade.php`
    - e.g. `home/hero`
  - **Fixed defaults**: `data_type: Custom`, `method_type: GET`, `live_edit: 1`, `shared: 0`, `is_mandatory: 0`, `individual_cache: 0`, `is_seo_module: 0`
- Duplicate check is idempotent — checks both the prefixed alias (`MODULE_HOME_HERO`) and the legacy unprefixed form (`HOME_HERO`), so it is safe to re-run even after upgrades

**Example**:
```bash
php artisan cms:register-modules-from-view-folder
# Prompts: Theme folder? sapphire
# Prompts: Site Id? 1
```

**Example output**:
```
Scanning directory: .../resources/views/vendor/hashtagcms/fe/sapphire
Registering Module: Home Hero [MODULE_HOME_HERO] -> home/hero
Registering Module: Blog Listing [MODULE_BLOG_LISTING] -> blog/listing
Module MODULE_HOME_HERO already exists. Skipping...
Successfully registered 12 modules.
```

---

### cms:language-install

Install additional language translation data into a HashtagCMS installation by running the relevant seeders for the selected languages, and add the languages to a site.

**Usage**:
```bash
php artisan cms:language-install {langs?} {--langs=} {--site-id=1}
```

**Arguments**:
- `langs` — Comma-separated ISO language codes (e.g. `fr`, `de`, `ar`)
- `--site-id` — The site to add the languages to (default `1`)

**Example**:
```bash
php artisan cms:language-install fr,de
```

**What it does**:
- Validates the provided language codes against available translation seeds in `Database/Seeds/Translations/`
- Warns about unsupported codes and skips them
- Runs the following seeders for valid languages:
  - `LangsTableSeeder`
  - `CountryLangsTableSeeder`
  - `SitesTableSeeder`
  - `CategoriesTableSeeder`
  - `PagesTableSeeder`
  - `StaticModuleContentsTableSeeder`
- Adds each language to the site (`lang_site`) and updates the site's language count

---

### cms:auth

Copy the frontend login and register controllers into your app, to change how sign-in works. The routes use your copy once it exists.

**Usage**:
```bash
php artisan cms:auth
```

**Generated Files**: `app/Http/Controllers/LoginController.php`, `app/Http/Controllers/RegisterController.php`

---

### cms:showInstructions

Prints the steps to finish an install (database settings, `cms:install` or `/install`). Run after `composer require`.

```bash
php artisan cms:showInstructions
```

---

### cms:test-adminpanel

Runs the package's admin panel tests. With no option it runs the browser (Dusk) tests on a separate SQLite file;
`--no-dusk` runs the HTTP tests only. Options: `--filter=`, `--group=` (default `adminpanel`), `--testdox`. See
[Testing](testing.md).

```bash
php artisan cms:test-adminpanel --no-dusk
php artisan cms:test-adminpanel
```

---

### Setup

#### cms:setup-standalone

Setup the application for standalone usage (usually when using as an API or separate frontend).

**Usage**:
```bash
php artisan cms:setup-standalone {--force}
```

**What it does**:
- Publishes configuration, assets, and views
- Asks for the URL of the HashtagCMS server whose API this site reads
- Sets `HASHTAGCMS_ENABLE_EXTERNAL_API=true` and `HASHTAGCMS_EXTERNAL_API_BASE_URL` in `.env`, so site configs, page
  data and login come from that API (see [External API Loading](36-external-api-loading.md))

---

### Data Management

#### cms:exportdata

Export database data to PHP Seeder files.

**Usage**:
```bash
php artisan cms:exportdata
```

**What it does**:
- Generates PHP Seeder classes for specified tables
- Creates `BaseSeeder.php` helper
- Creates `DatabaseSeeder.php` to run all seeders
- Useful for migrating data between environments

**Export Location**: `database/seeders/` (default)

**File Structure**:
```
database/seeders/
├── SiteTableSeeder.php
├── LangTableSeeder.php
├── PageTableSeeder.php
├── DatabaseSeeder.php
└── ...
```

**Options**:
```bash
# Export specific tables
php artisan cms:exportdata --tables=sites,categories

# Exclude specific tables
php artisan cms:exportdata --exclude=sessions,jobs

# Limit records per table
php artisan cms:exportdata --limit=100

# Custom output directory
php artisan cms:exportdata --output=database/my_seeds
```

---

#### cms:importdata

Import data by running the generated seeders.

**Usage**:
```bash
php artisan cms:importdata
```

**What it does**:
- Wrapper around `php artisan db:seed`
- Optionally updates site domain matching APP_URL
- Can check for existing records to avoid duplicates

**Options**:
```bash
# Run specific seeder class
php artisan cms:importdata --class=DatabaseSeeder

# Force run in production
php artisan cms:importdata --force

# Update site domain to match .env APP_URL
php artisan cms:importdata --update-domain

# Check existing records (idempotent seed)
php artisan cms:importdata --check-existing
```

---

### Publishing Assets

#### Publish Configuration

```bash
php artisan vendor:publish --tag=hashtagcms.config
```

**Publishes**:
- `config/hashtagcms.php`
- `config/hashtagcmsadmin.php`
- `config/hashtagcmsapi.php`
- `config/hashtagcmscommon.php`

---

#### Publish Frontend Views

```bash
php artisan vendor:publish --tag=hashtagcms.views.frontend
```

**Publishes**: `resources/views/vendor/hashtagcms/fe/` and the translations in `resources/lang/vendor/hashtagcms/`

**Contents**:
- Theme templates
- Layout files
- Module views
- Partial views

---

#### Publish Admin Views

```bash
php artisan vendor:publish --tag=hashtagcms.views.admin        # every admin view
php artisan vendor:publish --tag=hashtagcms.views.admincommon  # only the shared parts
```

**Publishes**: `hashtagcms.views.admin` copies `resources/views/vendor/hashtagcms/be/`; `hashtagcms.views.admincommon`
copies only `be/modern/common/` and `be/modern/index.blade.php` (the layout, listing and form templates).

---

#### Publish Assets

```bash
php artisan vendor:publish --tag=hashtagcms.assets
```

**Publishes**: `public/assets/hashtagcms/`

**Contents**:
- CSS files
- JavaScript files
- Images
- Fonts

---



#### Publish All Views
 
 ```bash
 php artisan vendor:publish --tag=hashtagcms.views.all
 ```
 
 **Publishes**:
 - `resources/views/vendor/hashtagcms/fe`
 - `resources/views/vendor/hashtagcms/be`
 - `resources/lang/vendor/hashtagcms`
 - `resources/assets/hashtagcms`
 
 ---
 
 #### Publish All

```bash
php artisan vendor:publish --provider="HashtagCms\HashtagCmsServiceProvider"
```

Publishes everything at once.

---

## Common Command Workflows

### Fresh Installation

```bash
# Tables, data, assets, storage link and your admin, in one step
php artisan cms:install --admin-email=you@example.com
```

`cms:install` publishes the assets and makes the storage link itself. To start over on an installed site, run it
again and answer `y` (this deletes all data).

---

### Development Setup

```bash
# 1. Publish views for customization
php artisan vendor:publish --tag=hashtagcms.views.frontend
php artisan vendor:publish --tag=hashtagcms.views.admincommon

# 2. Publish config for customization
php artisan vendor:publish --tag=hashtagcms.config

# 3. Generate custom controller
php artisan cms:controller MyController

# 4. Generate custom model
php artisan cms:model MyModel
```

---

### Migration & Backup

```bash
# Export current data
php artisan cms:exportdata

# Fresh install (core migrations, seed and package migrations, in the right order;
# a plain migrate:fresh + db:seed misses the package migrations)
php artisan cms:install --admin-email=you@example.com

# Import backed up data
php artisan cms:importdata
```

---

### Update Workflow

Read the **Upgrading** notes of each version in the [changelog](../changelog.md) first (3.1.4, for example, moves
old uploads to the public disk).

```bash
# 1. Backup data
php artisan cms:exportdata

# 2. Update package
composer update hashtagcms/hashtagcms

# 2b. See what this version needs, with the command for each step (changes nothing)
php artisan cms:upgrade-check

# 3. Run migrations
php artisan migrate

# 4. Publish new assets, and bump the asset version so browsers fetch them
php artisan vendor:publish --tag=hashtagcms.assets --force
php artisan cms:version-bump

# 4b. A package added since the install: its migrations and admin modules
php artisan cms:packages-register

# 5. Clear caches
php artisan cache:clear
php artisan config:clear
php artisan view:clear
php artisan route:clear

# 6. Check again: nothing should be left to do
php artisan cms:upgrade-check
```

---

## Next Steps

- [Configuration](26-configuration.md) - Configure your CMS
- [Deployment](27-deployment.md) - Deploy to production
- [Troubleshooting](29-troubleshooting.md) - Solve common issues
