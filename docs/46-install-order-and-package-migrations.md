# Install order and package migrations

Status: **done in 3.1.3** (2026-12-06). Found 2026-11-10 while installing HashtagCMS v3.0.9 together with `hashtagcms/invoice` v1.

What shipped: `cms:install` and the browser installer run the app's and core's migrations, then the seed, then the
package migrations, then fire `HashtagCms\Events\HashtagCmsInstalled` (`HashtagCms\Core\Installer\InstallSteps`).
`cms:install` shows the real error of a failing step and gives the ".env" hint only when the database cannot be
reached. `php artisan cms:packages-register` runs the hook for a package added later. The package rule is in
[docs/44](44-creating-a-package.md). `tests/Feature/InstallOrderTest.php` covers a fresh install with a sample
package whose migration writes data. `hashtagcms/invoice` 1.0.1 and `hashtagcms/workflows` 1.0.2 guard their
permission rows. The original analysis follows.

## The problem

`php artisan cms:install` failed with:

```
Unable to connect database. Did you change the .env file?
SQLSTATE[23000]: Integrity constraint violation: 1452 ... cms_permissions_user_id_foreign ...
insert into `cms_permissions` (`module_id`, `user_id`, `readonly`) values (1, 1, 0)
```

The message is misleading: the database connected fine.

### Root cause

- `CmsInstall::installNow()` runs `migrate` (or `migrate:fresh`) for **all** migrations, including those auto-loaded by installed packages, and only afterwards runs `HashtagCmsDatabaseSeeder`.
- The seeder is what creates user 1 (`UsersTableSeeder`) and the core `cms_modules`.
- `hashtagcms/invoice` ships the migration `2026_11_09_000004_add_invoice_modules_to_cms_modules.php`. It inserts modules into `cms_modules` and grants user 1 access in `cms_permissions`.
- At migration time the tables exist but are empty, so the foreign key to `users.id = 1` fails.

In short: a package migration did seed-style work that depends on seeded rows, and core gives packages no safe place to do that work.

A second, unverified risk: if such a migration inserts `cms_modules` rows before `CmsModulesTableSeeder` runs, the seeder may collide with them or skip itself.

### Workaround that worked

```bash
php artisan migrate:fresh --force --path=database/migrations --path=vendor/hashtagcms/hashtagcms/database/migrations --realpath
php artisan db:seed --force --class='HashtagCms\Database\Seeds\HashtagCmsDatabaseSeeder'
php artisan migrate --force
```

Core schema, then seed, then package migrations.

## Proposed changes

### A. Core (`hashtagcms/hashtagcms`)

1. **Fix install order** in `src/Console/Commands/CmsInstall.php` (`installNow`): `migrate:fresh` limited to the app and core migration paths, then the seeder, then a plain `migrate` for package migrations.
2. **Fix error handling** in the `catch` of `handle()`: catch `QueryException` (and other exceptions) separately and print the real message. Show the ".env" hint only for connection failures. Check the exit code of each `Artisan::call` instead of ignoring it.
3. **Package contract / hook.** Add an event (for example `HashtagCmsInstalled`) or a documented `cms:modules:register` step that packages can use to register modules and permissions after the core seed.
4. **Document the rule** in `docs/44-creating-a-package.md`: migrations create schema only; modules, permissions and other data go through the hook.
5. **CI test**: a fresh `cms:install` with a sample package that has a data-writing migration must exit cleanly.

### B. `hashtagcms/invoice`

1. Make `2026_11_09_000004_add_invoice_modules_to_cms_modules.php` safe on a fresh install: skip the `cms_permissions` grant when user 1 does not exist.
2. Check whether the grant is needed at all. `CmsModuleInfo` and `Viewer` bypass `CmsPermission::has()` for admins, so the grant for user 1 may be redundant (verify that user 1 counts as admin there).
3. Move module registration out of the migration into an `invoice:install` command or the core hook from A3 (core already has a `RegisterModules` command).

## Done when

- `php artisan cms:install` works on an empty database with `hashtagcms/invoice` installed.
- A failing install shows the real error.
- Package authoring docs state the rule.
- CI covers fresh install with a package.
