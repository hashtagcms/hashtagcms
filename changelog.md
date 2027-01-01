# Changelog

What changed in each HashtagCMS release, newest first. Before you update, read the **Upgrading** part of every version you skip. After you update, run `php artisan cms:upgrade-check` (3.1.4 and later): it shows what your app still has to do.

## v3.1.6

Menus and category properties you manage in the admin, a Menus API, and a more compact left menu.

### Upgrading

After `composer update`, run `php artisan cms:upgrade-check`. It lists what your app still has to do (steps 1, 2 and 4 below), with the command for each.

1. Run `php artisan migrate`. It adds:
   - the tables `category_props`, `category_category_props` and `category_prop_langs`, where they don't exist yet
   - the new columns of `menu_managers`
   - the Category Properties, Category Property Mapping and Menu Manager items in the admin menu
2. Refresh your app's copy of the admin and installer assets. `composer update` does not replace them, so without this step the admin keeps the old left menu.
   ```bash
   cp -R vendor/hashtagcms/hashtagcms/public/assets/be/. public/assets/hashtagcms/be/
   cp -R vendor/hashtagcms/hashtagcms/public/assets/installer/. public/assets/hashtagcms/installer/
   ```
   - If you set `BE_RESOURCE_VERSION` in `.env`, run `php artisan cms:version-bump --be`.
   - Then hard-reload the admin page.
3. Give staff who are not super admins the right to the new items, if they should see them.
4. If you build the admin assets yourself, update `@hashtagcms/admin-ui-kit` to 2.1.4 in your `package.json` and build again. To get the new build files too, copy `package.json` and `webpack.config.js` from `vendor/hashtagcms/hashtagcms/resources/support`, and `app.scss` from `vendor/hashtagcms/hashtagcms/resources/assets/be/modern/sass` to `resources/assets/hashtagcms/be/modern/sass`. Node.js 22.22.3 or 24.15 or later is needed.

### New

**Menu Manager** (Layout > Menu Manager, [docs/51](docs/51-menu-manager.md))

- Make a header, a footer or any other menu in the admin, with one level of items inside an item.
- Each item has a name per language, can be published or unpublished, and is sorted by dragging.
- An item can have an icon, a tag image, a page, a category and a platform. It can be for signed-in visitors only, carry an action and a version for a mobile app, or show a module instead of a link.
- Theme views read a menu with `htcms_get_menu('header')`, and the HTML of a module with `htcms_get_module_html('ALIAS')`.
- The bundled theme shows the `header` and `footer` menus. Without them it looks as before, and the header lists the categories.
- It uses the `menu_managers` and `menu_manager_langs` tables that every install already has. New models: `MenuManager` and `MenuManagerLang`.

**Menus API** ([docs/30](docs/30-api-reference.md))

- `GET /api/hashtagcms/public/sites/v1/menus` returns the menus for apps and headless frontends: `{"data": {"header": [...], "footer": [...]}}`.
- `lang`, `platform`, `group` and `page` are optional.
- Items that need a login are included with `loginRequired: true`, and the frontend decides what to do with them.
- The answer is cached for one hour (`HASHTAGCMS_CACHE_MENUS_TTL`). A change in Menu Manager shows at once.
- On a site that loads from an external API, `htcms_get_menu()` gets the menus from there (`HASHTAGCMS_MENUS_API`).

**Category Properties** (Categories > Category Properties, [docs/08](docs/08-categories.md))

- Name and value properties for categories. All sites share the properties, and each site gives them to its own categories, per platform.
- A value can be translated. Without a translation, the property's own value is used.
- Category Property Mapping lists which category has which property on which platform, to add or delete one at a time. A saved row opens as read-only text.
- Its Map Properties page adds or removes several at once for a category and platform.
- Site Settings has a Category Properties tab to copy them from another site or remove them, and Site Cloner copies them to the new site.
- Theme views read one with `htcms_get_category_prop('bannerColor', 'default')`, and page scripts from `_siteProps_.categoryProps` (`htcms_get_site_props()`).
- The load-data API returns them as `meta.category.categoryProps`. The site-configs API has `categoryProps` (each property once) and `categoryPropsMapping` (which category has which). Nothing else in these answers changes.
- A property that another site uses can't be deleted.
- A site that already has its own `category_props` and `category_category_props` tables keeps them and their data.
- New models: `CategoryProp`, `CategoryCategoryProp` and `CategoryPropLang`.

**Also new**

- `php artisan cms:start` starts the development server on the host and port in `APP_URL`, or on port 8000 when it has no port ([docs/22](docs/22-console-commands.md)).
- `HASHTAGCMS_ADMIN_LEFT_MENU_WIDTH` sets the width of the admin's open left menu, in pixels (`280`) or as a CSS length (`18rem`). In the config it is `left_menu_width` in `config/hashtagcmsadmin.php` ([docs/32](docs/32-config-reference.md)).

### Changed

**Admin left menu** (`@hashtagcms/admin-ui-kit` 2.1.4)

- The menu is more compact, 200px wide by default, and only its list scrolls.
- The collapsed menu shows its groups apart. Each has a line with an arrow that closes and opens the group, as the heading does in the open menu.
- The sort page shows Save also when there is only one top-level item.
- The default `BE_RESOURCE_VERSION` is `010120271200`.

**Install tracking is smaller and optional** ([docs/02](docs/02-installation.md))

- The browser installer counts an install when it finishes, not each time `/install` opens.
- It sends only the site's name, its address (and whether that is a local one), the version and `edition: php` (HashtagCMS Java sends `java`).
- A second event says that the installer was opened, with only the edition and version.
- Session recording and the automatic capture of clicks, forms and page views are gone.
- The install page says what is sent. `HASHTAGCMS_INSTALL_TRACKING=false` in `.env` turns it off.

### Fixed

- **PostgreSQL**: adding a category, page, blog, country, static module, module property or site from the admin failed with `column "id" does not exist`, and Site Cloner copied no categories, static modules or module properties. Other databases were not affected.
- **Missing translations**: `load-data`, `site-configs` and the website page answered a 500 error when a category (or, in `site-configs`, a country) had no text in the requested language. They now use the site's default language, or another language if it has no text there either.
- **Download**: the Download button of an admin list failed when the first record had no text in the current language or no related record. Those cells are now empty in the CSV.
- **`npm install` on Linux and Windows**: it stopped with `EBADPLATFORM`, because a package made only for Macs (`lightningcss-darwin-arm64`) was required. It is now optional. This only affected people who build the assets of this repository.
- **Building the admin in your own app** (`resources/support`):
  - Some admin styles were missing from the built CSS, because `app.scss` looked for the admin UI kit in the wrong folder.
  - The installer script was built outside `public/assets/hashtagcms`, where nothing reads it.
  - `cssnano` and `postcss` are updated, and `npm audit` is clean.

## v3.1.5

The module and hook APIs can answer HTML, and staff can be allowed to clear the cache. All of it is the same in the Java edition.

### Upgrading

1. Run `php artisan migrate`. It adds the `clear-cache` permission.
2. **Breaking:** if a client of yours reads `meta` from `load-module` or `load-hook`, take it from `load-data` instead.

### New

- **HTML from `load-module` and `load-hook`**: add `format=html` to `/api/hashtagcms/public/service/v1/load-module` or `load-hook`. The answer is the HTML alone (`text/html`), rendered through the theme views as on the website. Without `format` the answer is JSON.
- **`withCss` and `withJs`**, on the same two endpoints:
  - With `format=html`, `withCss=true` adds the stylesheets before the HTML, and `withJs=true` adds the scripts after it. They come from the header and footer content of the theme and the category.
  - Without `format=html` they add `css` and `js` lists to the JSON: `{"href"}`, `{"src"}` or `{"inline"}`, with the tag's other attributes.
- **`clear-cache` permission**: a Staff user whose role has it can use the private cache endpoints (`keys`, `clear-all`, `clear-key`, `clear-site-config` and `clear-load-data` under `/api/hashtagcms/private/cache/v1/`).
  - Admins keep access as before, and visitors still get `403`.
  - The permission is given to no role by default.

### Changed

- **`load-module` and `load-hook` answer only the module or the hook** (breaking):
  - The `meta` node is gone.
  - A module has only `id`, `name`, `alias`, `viewName`, `dataType`, `data` and `moduleProps`. Its SQL `dataHandler`, query, cache and admin settings are no longer sent.
  - A hook has `id`, `name`, `alias`, `direction` and its `modules`.

## v3.1.4

One address per page for search engines, a sitemap, events and webhooks, an admin sign-in page, and many security fixes.

### Upgrading

After `composer update`, run `php artisan cms:upgrade-check`. It lists which of these steps your app still needs, with the command for each.

1. Run `php artisan migrate`. Until it has run, saving a module in Settings > CMS Modules fails. It adds:
   - the `permissions.description` and `cms_modules.menu_group` columns
   - the `site_id` foreign keys on `site_user` and `galleries`
2. On Laravel 11 or later, move images uploaded before this release from `storage/app/private/media` to `storage/app/public/media`. Run `php artisan storage:link` if `public/storage` does not exist yet. New installs need neither step.
3. Refresh your app's copy of the admin and installer assets. `composer update` does not replace the files in `public/assets/hashtagcms`, so without this step the admin keeps the old script and styles.
   ```bash
   cp -R vendor/hashtagcms/hashtagcms/public/assets/be/. public/assets/hashtagcms/be/
   cp -R vendor/hashtagcms/hashtagcms/public/assets/installer/. public/assets/hashtagcms/installer/
   ```
   - Or run `php artisan vendor:publish --tag=hashtagcms.assets --force`. It also overwrites `resources/assets/hashtagcms`, so use it only if you have not edited those files.
   - If you build the admin assets yourself, update `@hashtagcms/admin-ui-kit` to 2.1.3 and rebuild.
   - If you set `BE_RESOURCE_VERSION` in `.env`, run `php artisan cms:version-bump --be`.
   - Then hard-reload the admin page.
4. If you published the theme views, publish `_layout_/index.blade.php` and `_layout_/lottie.blade.php` again to get the Body Class and festival player fixes.
5. If a script of yours reads `window.Laravel`, change it:
   - on the website, read the `csrf-token` meta tag or `window.HashtagCms.configData`
   - in the admin, read `window.HashtagCms.csrfToken` and `window.HashtagCms.adminConfig`

### New

**SEO** ([docs/49](docs/49-seo-canonical-urls-and-sitemap.md))

- **One address per page**: the site's default language and platform are left out of every URL (`/example`). Another language or platform keeps both (`/hi/web/example`).
- Any other spelling (`/en/web/example`, `/web/example`, `/hi/example`, a trailing slash) answers a 301 to that address. `HASHTAGCMS_REDIRECT_DEFAULT_PREFIX=false` turns it off.
- Every page prints `<link rel="canonical">` and, with more than one language, hreflang and x-default links (`HASHTAGCMS_HREFLANG`). A Meta Canonical set in the admin still wins.
- The load-data API returns them as `meta.canonicalUrl` and `meta.alternates`. A site prop `canonical_base` fixes the base for a headless frontend or CDN.
- `htcms_get_path()` and `htcms_get_language_url()` follow the same rule. New helper: `htcms_get_canonical_url()`.
- **Sitemap**: `/sitemap.xml` lists the site's published, public categories and pages per language. Pages that are hidden from listings, need a login, are outside their publish window or are marked noindex are left out.
- `HASHTAGCMS_SITEMAP=false` turns the sitemap off, and `HASHTAGCMS_SITEMAP_CACHE_TTL` sets its cache in minutes. The `sites/v1/sitemap` API returns the same list as data, for a frontend on the external API (`HASHTAGCMS_SITEMAP_API`).

**Events and webhooks** ([docs/48](docs/48-events-and-webhooks.md))

- Every create, update, delete, publish, unpublish and sort in the admin fires `CmsDataChanged`, after the data is saved.
- Listen to it in your own code, or set a webhook (`HASHTAGCMS_WEBHOOK_URL`, or `events.webhooks` in `config/hashtagcms.php`) to receive it as signed JSON, with retries.
- The event and its body are the same in the Java edition.

**Admin sign-in and address**

- The admin has its own sign-in page at `/admin/login`, with forgotten-password and reset pages. A guest who opens an admin page comes back to that page after signing in.
- Only Staff can sign in there, with 5 tries a minute per e-mail and address. The form gives the same answer for every e-mail. An AJAX or JSON call from a guest gets `401`.
- `HASHTAGCMS_ADMIN_BASE_PATH` (default `admin`) moves the admin panel. With `cms-admin` it is at `/cms-admin`, and `/admin` answers 404.

**Site Cloner and language copy**

- Site Cloner can run on the queue, so a large site no longer times out. The screen shows one bar per step, with what was copied, what already existed and what failed.
- Under the copy button, choose Automatic (default), In the background or Right now (`HASHTAGCMS_COPY_RUN_MODE`: `auto`, `queue` or `now`).
- Automatic uses the background only when a real queue is set and a worker is running. Otherwise the copy runs right away and the result says why.
- `HASHTAGCMS_SITE_CLONER_QUEUE` names the queue, if you don't want the default one.
- A new language gets its content from the site's default language. It used to come from the first language. Each table is copied in one transaction, so a retry never leaves a half-copied table.

**Admin menu sections**

- HashtagCMS's own menu items sit under a "HashtagCMS" heading, so your own items stay apart.
- Set the heading of an item in Settings > CMS Modules ("Menu Section"), for example `Billing`. Items without one have their own section.

**Also new**

- `php artisan cms:upgrade-check` shows what an app still has to do after an update, and changes nothing. Use `--json` for CI. The exit code is 1 when something must be done.
- A 404 page with a link home. An app with its own `errors.404` view keeps it, and the API still answers JSON.
- The Roles Rights form has a description field.
- Lazy loading guard, for HashtagCMS's own models only. A relation that was not loaded in advance throws an error in `local` and `testing`, and writes a warning to the log in production.
  - `HASHTAGCMS_PREVENT_LAZY_LOADING=false` turns it off.
  - `HASHTAGCMS_LAZY_LOADING_ACTION` is `auto` (default), `throw` or `log`.
- GitHub Actions run the tests on PHP 8.3 and 8.4, an install check on four databases, PHPStan, Semgrep and dependency audits.

### Changed

**Installing**

- Both installers now make the `public/storage` link. Before, every uploaded image answered 403 until someone ran `php artisan storage:link`.
- Both switch `app/Models/User.php` to `HashtagCms\User` and comment out Laravel's stock welcome route, which hid the CMS home page.
- A file you have customised is left alone. When a step can't be done, the install still finishes and shows the manual step at the end.

**Admin**

- Uploads go to the `public` disk, which is what `/storage` serves. Set `HASHTAGCMS_MEDIA_DISK` to use another disk, such as `s3`.
- Records that HashtagCMS can't run without can't be deleted, and the message says why. Examples are site 1, user 1, a site's default language or theme, and the core admin modules ([docs/16](docs/16-users-permissions.md)).
- Deleting a site also removes its staff links and gallery rows.
- Validation errors show as a message and point at the field, and the input is kept. An empty password on the author form keeps the current one.
- The Add New button follows the edit right, and CMS Logs has none.
- `/create` and `/edit` on modules without a form open the module's list instead of an error page.
- A refused write answers 403 (it was 400). A read-only user who opens `/create` gets the 403 page.
- A staff user with no modules is told that an administrator has to grant them in Users > Permission.
- Dashboard tiles follow the user's read rights, and today's count is for the current site.
- CSV downloads are named `<module>-<date>.csv`.
- The default `BE_RESOURCE_VERSION` is `131220261300`, built on `@hashtagcms/admin-ui-kit` 2.1.3.

**Website and API**

- A site's Domain also matches with another port, scheme or a leading `www.`. An install with only one site serves it for any domain, with a warning in the log. With several sites and no match, the page answers a clear 404.
- `/logout` is POST only. `GET /logout` shows a sign-out button, so a link on another site can't sign you out.
- The language switcher keeps the page: on `/blog/my-post` it links to `/hi/web/blog/my-post`.
- `window.Laravel` is gone from the theme and the admin. Media paths are in `window.HashtagCms.configData.media`.
- The generator tag is `HashtagCMS (https://www.hashtagcms.org/)`, still without a version number.
- A wrong method under the API prefix answers JSON 405, and an unknown path JSON 404. `load-module` and `load-hook` answer 400 without a name.
- Register returns the user resource, a comment needs `category_id`, and the newsletter answers "Thank you." for an e-mail that is already subscribed.

### Security

- **Who manages whom** ([docs/16](docs/16-users-permissions.md)): you can only manage people and roles ranked below you: super admin, then admin, then staff, then visitors.
  - An admin can no longer give an admin role, edit an admin or super admin, or change their own rights.
  - Nobody can delete their own account.
  - A super admin can edit their own account, except that the last one can't remove their own super admin role or Staff type.
- **Installer**: deleting the `site_installed` site prop reopened `/install`, which could reset the first admin's e-mail and password. The CMS now counts as installed while a site or an admin exists, and system props can't be deleted.
- **Flash message**: the site-wide message box printed its message as HTML, so a link could run a script on the site (reflected XSS). The message is now plain text.
- **Service modules** can't call cloud metadata or link-local addresses (`HASHTAGCMS_SERVICE_ALLOWED_HOSTS`, `HASHTAGCMS_SERVICE_BLOCK_PRIVATE`).
- **Page Manager and Gallery** check site access on every request, and "remove modules" accepts only its own columns.
- **Admin search** only searches listed columns, never hidden ones. The login page escapes its error message.
- **Seeded admin**: it gets a random `remember_token` instead of the same one in every install.

### Fixed

- **Site settings**: "Remove selected" deleted the real modules, themes, categories and props. It now only detaches them from the site, asks first, and never removes the site's default category or theme or a system prop.
- **Site Cloner on a real queue**: a clone came out empty, because the worker had no signed-in user. It now acts as the user who asked for it.
- **Languages**: a new language got no content, because the copy called a method that did not exist.
- **Festivals**:
  - A change shows on the website at once, and the CSS Position field is saved.
  - The Lottie player shows only when there is a Lottie file.
  - Autoplay, loop and the other switches work on PostgreSQL.
- **Dynamic patterns**: a category with required and optional parts (`{a}/{b?}`) answered 404 when the URL gave both ([docs/08](docs/08-categories.md)). A `{year}/{slug}` pattern now keeps each value in its own parameter.
- **Register form**: invalid input printed a raw JSON error. The errors now show on the form.
- **Theme**:
  - The theme's Body Class is now used on `<body>`.
  - The contact page shows `hello@hashtagcms.org`.
  - The blog module links to the blog, and the footer has no stray closing tags.
  - A page without a date no longer shows "0 seconds ago".
- **Sorting** works on PostgreSQL, and sorting the gallery no longer crashes.
- **Queue and HTTP calls**: the sync queue runs pending retries and survives a job class that no longer exists, and calls to external services have a timeout.

## v3.1.3

A full install from the terminal, new comment, password and blog APIs, custom permissions, and many security fixes.

### Upgrading

1. Run `php artisan migrate`. It adds the `download` permission and gives it to every role that has `read`, fixes the seeded Social module for PostgreSQL, and removes HTML already saved in the name, e-mail and phone of contacts and comments.
2. If a script of yours clears the cache with GET, change it to POST.
3. If you gave read-only grants and expected delete or publish to keep working, take the read-only flag off those grants.
4. If your own code uses the `Media` or `MediaLang` models, remove those references. The models never had tables and are gone.
5. If you set `BE_RESOURCE_VERSION` in `.env`, run `php artisan cms:version-bump --be`. The default is now `061220261330`.
6. If you build the admin assets yourself, update `@hashtagcms/admin-ui-kit` to 2.0.7.

### New

**Installing**

- `php artisan cms:install --admin-email=you@example.com` finishes the whole install without opening `/install`.
  - More options: `--admin-password` (a random one is printed once when left out), `--admin-name`, `--site-name`, `--site-title`, `--site-domain` and `--site-context`.
  - Without `--admin-email` it works as before and points to `/install`.
- `php artisan cms:install-unlock` frees an install that another browser has started.

**API**

- **Comments**: `GET public/common/v1/comments` lists a site's comments without e-mail addresses, and `POST public/common/v1/comment` saves one (5 a minute, `hashtagcmsapi.throttle_comment`).
- **Password reset**: `POST public/user/v1/password/forgot` and `POST public/user/v1/password/reset` (5 a minute, `hashtagcmsapi.throttle_password`). The answer never tells whether an e-mail is registered.
- **Blog story**: `GET public/sites/v1/blog/story` returns one published post with the same keys as `blog/latests`, or 404.
- **Internal key**: `HASHTAGCMS_API_INTERNAL_KEY` is for a trusted frontend, which sends it as `X-Htcms-Internal-Key`. The API then takes the visitor's IP from `X-Forwarded-For`, so limits count visitors and not the frontend server. It is empty by default, and then nothing changes.

**Permissions** ([docs/47](docs/47-adding-your-own-permission.md))

- Add your own permission to an admin controller method with `#[AdminAction('export')]`, or check it with `$this->can('export', $record)`. Laravel's `@can`, `$user->can()` and `$this->authorize()` work in the admin too.
- Download (CSV export) has its own `download` permission. Untick it for a role in Roles Rights to stop it downloading.
- `hashtagcmsadmin.permissions.readonly_actions` lists what a read-only grant still allows. The default is `read` and `download`.

**Packages** ([docs/44](docs/44-creating-a-package.md))

- The event `HashtagCms\Events\HashtagCmsInstalled` fires after an install. Packages add their admin modules and permissions there, and listeners must be safe to run more than once.
- `php artisan cms:packages-register` does the same for a package added to an installed site.

### Changed

- **Install order**: the app's and core's migrations run first, then the seed, then the packages' migrations. A package migration that needed seeded data failed on a fresh install.
- **Install errors**: `cms:install` says it can't connect to the database only when that is the problem. Otherwise it prints the real error, and it exits with 1 on failure.
- **Login**: a staff user who signs in on `/login` with no page to return to goes to the admin.
- **API limits**: each limit has its own counter. Before, analytics calls used up the contact form's limit.
- **API errors**: an unknown site, language or platform is 404. A parameter sent as an array is 400 (it was a 500). An unexpected error no longer shows the raw message.
- **Site config API**: `conversionRate` and `conversionRateForSite` are numbers (they were strings).
- **`cms:setup-standalone`** asks only for the API server's URL, and writes `HASHTAGCMS_ENABLE_EXTERNAL_API` and `HASHTAGCMS_EXTERNAL_API_BASE_URL`. It used to write settings that nothing reads.
- **`cms:language-install`** adds the installed languages to the site (`--site-id`, default 1), so they show up straight away.
- **Config**: the `domains` example and `context` in `config/hashtagcms.php` both use `hashtagcms`.
- **Docs**: a Key terms table, every page in the index, real menu and command names, and no more settings that nothing reads. Everything in this repository is free. MongoDB, SSO and Figma are in the separate `hashtagcms-extended` package. The 3.0.0 release notes moved to `docs/release-notes/`.
- **Repository**: removed two documents that were committed by mistake.

### Security

- **Browser installer**: anyone who reached `/install` first could take the admin account. Now the browser that opens it first owns the install until it finishes, and others see "Installation in progress" (423). An idle claim ends after 30 minutes (`HTCMS_INSTALLER_CLAIM_MINUTES`).
- **Uploads** ([docs/12](docs/12-media.md)): the admin accepted any file type, even `.php`. Only image (no SVG), video, audio, PDF and office files are accepted now, under a random name. Change the list with `HASHTAGCMS_UPLOAD_ALLOWED_EXTENSIONS`.
- **Site access**: a user granted some sites could change any site's settings and categories. Other sites now answer 403, and the site list shows only the user's own. A super admin still has every site.
- **Read-only grants** allow read only. Before, a user whose role could delete, publish or approve still could.
- **Public forms**: contact, comment and newsletter values are stored as plain text, and the comment form takes only its own fields. Before, a visitor could put a link over the admin's contacts page.
- **Comments**: the website's comment list no longer returns the commenters' e-mail addresses.
- **Password reset**: the form no longer tells whether an e-mail is registered.
- **Cache**: the private `cache/v1/clear-*` routes are POST only. `?clear_cache` on a page works only with `APP_DEBUG` on or for a signed-in admin user.
- **Admin routes**: helper methods of controllers can't be called as URLs. `category/insertCategory` and `language/translateNow` are POST, check the edit right, and accept only known columns or tables.

### Fixed

- **Several sites**: a second site on its own domain could be served as site 1 when `CONTEXT` named site 1. The request's domain now wins.
- **Flash messages** never showed on the website.
- **Module edit**: a module's saved flags (SEO module, cache, shared, mandatory, live edit) showed unticked, so saving again set them to 0.
- **Saving from a script**: a save without `backURL` gave an error. A JSON request that fails validation now gets 422 JSON.
- **Gallery**: uploading several files at once always failed.
- **Comments**: a list by `category_id` alone was always empty.
- **Query modules on another database** run on the connection named in their Description. A Description that isn't a connection now uses the default database.
- **Latest blogs**: a post whose author's account no longer exists is listed again.
- **SQLite and PostgreSQL**: dropdown lists such as Author type were empty, the Social module failed on PostgreSQL, and `cms:validator` worked only on MySQL.

## v3.1.2

Login, admin list and installer fixes, and a version on theme assets.

### Upgrading

1. If you build the admin assets yourself, update `@hashtagcms/admin-ui-kit` to 2.0.5. If you keep your own copy of `resources/assets/be/modern/sass/app.scss`, add the three `@source` lines from the package's file.
2. If you lock pages through a module that is not the SEO module, mark that module as the SEO module.
3. If you have custom module handlers, implement `HashtagCms\Core\Contracts\CustomModuleHandler` on them. Without it they still work in 3.1.x and log a warning. A later release will require it.

### New

- **Asset versions**: `%{version}%` in theme and category header and footer content is replaced with `FE_RESOURCE_VERSION`, for example `%{css_path}%/app.css?v=%{version}%`.
  - The `htcms_get_css_resource()`, `htcms_get_js_resource()`, `htcms_get_image_resource()` and `htcms_get_resource()` helpers add it too. New helper: `htcms_asset_version()`.
  - `%{img_path}%` works the same as `%{image_path}%`.
- **`php artisan cms:version-bump`** (`--fe`, `--be`, `--set=`, `--show`) writes a new `FE_RESOURCE_VERSION` or `BE_RESOURCE_VERSION` to `.env`.
- **Strict custom modules**: `HASHTAGCMS_CUSTOM_MODULE_STRICT=true` refuses handler classes that don't implement `CustomModuleHandler`. It is off by default.

### Changed

- **Browser installer**: `/install` works on a fresh app without running `cms:install` first. Both installers switch a stock `app/Models/User.php` to `HashtagCms\User`, and leave a customised one alone.
- **Members-only pages**: only the page's main (SEO) module decides whether a page needs a login. Before, one members-only post in a list could lock the home page.
- **Missing pages** answer a 404 page in every environment. They used to answer JSON with status 200, or a 500 in production.
- **Before the install**, the site answers "Site is not installed" with a link to `/install` instead of a 500.
- **Delete confirm**: "Don't ask again" is remembered until the browser is closed.

### Security

- **Login**: the `redirect` parameter accepts only a path on this site (it was an open redirect).
- **Category settings**: the admin accepts only known columns, and always works on the current site. Before, a staff member with edit rights could change another site's categories.
- **npm packages**: updated, and `npm audit` is clean (it reported 11, 1 of them critical).

### Fixed

- **Publish and approve** in admin lists failed with `405` since 3.1.1.
- **Too many redirects**: a signed-in user who opened `/login` could be sent back to it without end.
- **External API login**: with `HASHTAGCMS_ENABLE_EXTERNAL_API=true`, a signed-in user was forgotten on the next request. `HASHTAGCMS_EXTERNAL_SESSION_USER_PROVIDER=false` turns the fix off.
- **Config cache**: some code read `APP_ENV` and `APP_URL` in a way that returns nothing once the config is cached.
- **Admin styles**: classes used only inside the admin UI kit were missing from `app.css`.

## v3.1.1

A security release for the admin.

### Upgrading

1. Add `#[ChangesData]` (`HashtagCms\Core\Attributes\ChangesData`) to your own admin controller methods that write data. Don't add it to a method that only shows a page.

### Security

- **Changes need a POST**: an admin method that changes data no longer runs on a `GET` or `HEAD`, and answers `405`. Before, a link that a signed-in staff member clicked could save, delete, copy or grant permissions. `store`, `update`, `destroy`, `delete`, `publish`, `unpublish` and `updateIndex` are covered by name.
- **Delete and publish only where offered**: a read-only list or a log could still be made to delete or publish. It now works only when the module has `delete` in `$actionFields`, or, for publishing, `publish_status` in `$dataFields` or `publish` in `$actionFields`. A module that declares neither property works as before.

## v3.1.0

Security hardening, bug fixes and better performance.

### Security

- **Installer**: once the CMS is installed, `/install` redirects to the home page and its other addresses answer `403`. The steps have CSRF protection.
- **Admin routes**: only public controller methods can be called, a controller that isn't registered is refused, and site access is checked when switching sites.
- **Search**: only known operators, columns and relations are accepted, and Contributors find only their own records.
- **Cache API**: only signed-in Admin and Staff users can list or clear the cache. POST works as well as GET.
- **Login API**: limits on login and register (`throttle_login`, `throttle_register`), and signing out cancels the user's tokens.
- **Errors**: production no longer shows exception messages, and a redirect after a too-large upload stays on the same site.

### Fixed

- The newsletter, subscribe and configure endpoints under `/public/common/v1/` work again.
- Latest blogs API: an error no longer answers 200, and is no longer cached.
- Admin errors such as "not found" and "not allowed" answer their own status.
- Site, category and theme relations no longer read columns that don't exist.
- A file name that failed on Linux (`Api\Etag`), and the default `login_api` and `logout_api` URLs.
- A leftover debug call in social login, and several errors on empty values.

### Changed

- Works with Laravel Octane and with `php artisan route:cache`.
- Fewer database queries when a console command starts and when modules load.
- Calls to an external API have a timeout.
- Detailed logs are written only with `debug_logging` on.

## v3.0.8

### Changed

- **API prefix**: `HASHTAGCMS_API_PREFIX` in `.env` sets the prefix of the API routes (`config/hashtagcmsapi.php`).
- **`api_secret` is gone**: the public API endpoints (`/configs/v1/site-configs`, `/sites/v1/load-data`) no longer need it, and `api_secrets` is removed from `config/hashtagcms.php`.
- **Cache endpoints** use the normal sign-in (`auth:sanctum`) instead of `api_secret`.

## v3.0.7

### New

- **Blade in content**: page content and teasers can contain Blade or PHP, which runs when the page is shown. If it fails, the raw content is shown.
- **Edit as raw source**: the page editor notices template code (Blade/PHP, JSP, Twig, Handlebars) and offers to turn off the rich text editor, so saving doesn't break it.
- **No read count**: put `<script>window.__disable_tracking__ = 1;</script>` in the `header_content` of a page or category to stop counting its views.
- **Helpers**: `htcms_render_content()`, `htcms_is_dynamic_content()` and `htcms_is_raw_source_content()`.

### Fixed

- Counting a page view no longer changes the page's `updated_at`.

## v3.0.6

- **Backend**: Updated design and layout. Added collapsible sections for module add/edit forms
- **Backend**: Site edit default currency selection issue is fixed.
- **Frontend**: Restricted pages crash issue fix after new laravel update.

## v3.0.5

### New

- A breadcrumb helper for the website.
- `htcms_get_current_date()` returns the time in the app's time zone (`Carbon::now()`).

### Fixed

- `toCamelCase` keeps text that is already camelCase, and unique checks in forms ignore deleted records.
- An unknown admin method answers a 404 instead of an error.
- The form helper handles attributes better, and file inputs show file names safely.
- The role permissions on the author form are printed safely, with `@json()`.
- The generator tag is a plain HTML5 meta tag, and meta and link tags are closed the HTML5 way.
- `QueryLogger::enableQueryLog()` and `getQueryLog()` can be called from outside the class.
- The key name in `searchData()` and the exception class in `CategoryController` were wrong.

### Changed

- `pouplate()` is now `populate()`.
- Code cleanup: unused code, debug statements, loose comparisons and indentation.

## v3.0.0

- Full release notes: [docs/release-notes/3.0.0.md](docs/release-notes/3.0.0.md)
- **Design & Frontend**:
    - Migrated entire frontend to **Tailwind CSS**.
    - New default theme based on Tailwind.
    - Fixed multiple frontend bugs.
- **Admin Panel (admin-ui-kit)**:
    - Rewritten using **Vue 3 Composition API**.
    - Re-engineered **Module Creator** for better modularity and speed.
    - Added **Module Type** CMS module for dynamic type management.
- **Core & Services**:
    - New **SiteClonerService** for robust site and language cloning.
    - Implemented a pipeline-based **Resolver** system (Site, Lang, Platform, Route).
    - Optimized **Middleware** and **ViewComposer**.
    - All long-running tasks are now **Queue-driven** (Laravel Jobs).
- **Custom Modules**:
    - Improved Custom Module Loader with advanced **Service Discovery**.
- **Security & Logging**:
    - Enhanced **CMS Policies** (RBAC) and site-wise permissions.
    - Improved system and audit logging infrastructure.
- **Documentation**:
    - Exhaustive technical audit and update of all 44 documentation files (00-43).

## v2.0.5

- **Core Helpers**:
    - **FormHelper**: Modernized with strict types, XSS prevention, and support for dynamic HTML elements via `FormHelper::element()`.
    - **FrontendHelper**: Refactored to use `config()` instead of `env()` for better stability.
    - **Translation**: Optimized translation logic in `htcms_trans` and deprecated `____()`.
    - **Resource Handling**: Enhanced `htcms_get_resource` for robust URL construction and trailing slash handling.

## v2.0.4

- **Admin View Resolution**: Implemented intelligent view resolution (`getViewNames`) supporting package namespaces (e.g., `hashtagcms-extended::`) and database overrides for listings and edits.
- **Routing Fix**: Admin routes now correctly respect the `base_path` defined in `config/hashtagcmsadmin.php`.
- **Configuration**: Removed unused `base_context`.
- **Module Parsing**: Enhanced `CmsModule` to handle nested URL paths using longest-prefix matching.

## v2.0.3

- **General**: Added configurable throttling (Rate Limiting) for critical endpoints:
    - User Profile Update
    - Analytics Publish
    - Contact Form
    - Configuration Form
    - Cache Management
- **Documentation**: Updated API documentation for cache management and rate limits.

## v2.0.0

- Few more things to add and why you should move to 2x
- Site copier is event driven
- Removed laravel/ui dependency
- Publish count is event driven
- Multiple refactoring and improvements are added. AdminCrud specially.
- All JS component for cms is now published to npm under @hashtagcms project.
- Improved CmsPolicy
- All large tasks are que/event driven
- Truly headless and can work as Standalone too.

## v1.5.2

- **Backend**: Sort module issue. Id can be string too.
- **General**: Improved routing and logging
- **General**: Added import export data command. Example added below.

### Exporting Data help

```bash
# Export all tables
php artisan cms:exportdata

# Export specific tables
php artisan cms:exportdata --tables=users,roles,permissions

# Exclude certain tables
php artisan cms:exportdata --exclude=logs,cache

# Limit records per table
php artisan cms:exportdata --limit=500

# Specify output directory
php artisan cms:exportdata --output=database/custom-seeders
```

### Features

- **Memory-Efficient Processing**: Handles large tables in batches
- **Smart Table Organization**: Respects foreign key dependencies
- **Error Handling**: Gracefully skips empty tables and provides detailed error messages
- **Flexible Options**: Selective table export, exclusion, and record limiting

### Importing Data

After exporting, you can import the data using the standard Laravel seeder command:

```bash
php artisan db:seed
```

Or use our enhanced import command that automatically updates site domains to match your environment:

```bash
# Import with domain updating
php artisan cms:importdata --update-domain

# Import a specific seeder class
php artisan cms:importdata --class=CustomSeeder --update-domain

# Force import in production
php artisan cms:importdata --force --update-domain
```

The `--update-domain` flag ensures that the domain field in the sites table is updated to match your APP_URL environment variable, which is essential when moving between environments.

- Sort module parse id to int. We don’t need to do that. Fixed.
- Improved routing and logging
- Added import export  data command
  - php artisan cms:exportdata
  - php artisan cms:importdata
- Unique link_rewrite update issue while updating the blog/content when you have multiple platforms enabled; is fixed now.

## v1.5.0

- **Frontend**: Added additional middleware support for frontend. You can add your own middleware in config/hashtagcms.php

## v1.4.9

- **Frontend**: Added directive support: app()->HashtagCms->layoutManager()->renderStack('scripts')

## v1.4.8

- **General**: Fixed route issue

## v1.4.7

- **General**: Moved to webpack from laravelmix

## v1.4.6

- **General**: Laravel v12 support

## v1.4.5

- **API**: Return expiry and roles, sites in user info

## v1.4.4

- **Backend**: Module creator has a typo bug. x was added mistakenly. Fixed.
- **Backend**: Js module -> Site-wise component has been updated. It is now generic for similar purpose task.
- **General**: API bug fixes.

## v1.4.3

- Laravel 11 support and cleanup

## v1.4.2

- **Backend/Frontend/API**: Added festival support. You can add lottie and schedule it.
- **API**: Added ServiceLater Support. Service url will be passed to view too.
- **Core**: Added module data modifier
- See how it works:
- Create class/method `App\Parser\ModuleDataModifier` -> `moduleAliasNameMethod($data, $moduleInfo)`
  and manipulate your data and return it. Works for API and views.
- Do not forget to run `php artisan migrate` if you are upgrading.

## v1.4.1

- **Backend**: Export the correct folder (neo) while installing the package
- **General**: Code cleanup
- **General**: Added webpack.mix.js while exporting assets

## v1.4.0

- **Backend**: Added command to export register and login controller
- **General**: Fixed autoload provider.

## v1.3.9

- **Backend**: assets files are in lowercase
- **Backend**: Showing roles in user listing
- **Backend**: Fixed some bugs and cleanup

## v1.3.8

**Major update:** this version needs a fresh installation.

- **General**: Compatible with laravel/framework": "^10.0"
- **Backend**: Moved from Vue 2 to Vue 3
- **Backend**: Added gallery module. You can now upload files/images.
- **Backend**: Added gallery module support with content editor
- **Backend**: Moved to bootstrap 5.0
- **Backend**: Improved Smart Copy Paste
- **Backend**: `direction` column in `hooks` table has default Null value now
- **Backend**: linked module and live edit bug while adding or editing frontend module
- **Backend**: Sitewise permission added
- **Backend**: Dashboard sub-modules data fetching issue on sitewise
- **API**: Refactored API. Used Resource to make key camelCase.
- **API**: modules props are returns as key/value pair
- **General**: Move Passport to Sanctum for authentication
- **Frontend**: Frontend can partially work with API. Usefull for microservices architecture.
- **Frontend**: Moved to bootstrap 5.0

## v1.3.7

- **Backend**: Fixed issue while adding category
- **Frontend**: Minor bug fixes while loading after running a test

## v1.3.6

- **Backend/Frontend**: Corrected folder structure for js libraries for future re-usability.
- **Backend**: Handle multi database in query module.
- **Backend**: Handle 'resultType=html' in service type. In case you need html from a service.
- **Backend**: Fixed saving module in PageManager if there is only one platform.
- **Backend**: Fixed minor issue on image/icon upload in site and theme

## v1.3.5

- Major changes (Need fresh installation)
- 'Tenants' will be called as 'Platforms' from now on. Since this CMS is built for corporates;
  multiple feedback received for 'tenant'. In corporate world site is a tenant and tenant is a platform.
- all tenant_id will be referred as platform_id.
- some tables have been removed and added few to make sense. index and primary keys are also fixed/added.
- shipped with two languages by default
- fixed site's lang count issue
- Added test cases

```bash
php artisan config:cache 
php artisan test vendor/hashtagcms/hashtagcms
```

## v1.3.4

- **API**: Send api header with modules

## v1.3.3

- How to update to v1.3.2 to v1.3.3:

```bash
  > composer upgrade 
  > php artisan migrate
  > php artisan make:seed CmsModuleTableSeeder
    open CmsModuleTableSeeder and paste below content in run()
     
        $table_name = 'cms_modules';
        $date = date('Y-m-d H:i:s');
        $cms_modules = array(
            array('name' => 'Module Properties','controller_name' => 'moduleproperty','display_name' => NULL,'parent_id' => '13','sub_title' => 'Manage Module Propeties','icon_css' => 'fa fa-cog','list_view_name' => NULL,'edit_view_name' => NULL,'position' => '30','created_at' => $date,'updated_at' => $date,'deleted_at' => NULL)
        );

        $res = DB::selectOne("select * from $table_name where controller_name='moduleproperty'");
        if (!$res) {
            DB::table($table_name)->insert($cms_modules);
        }
    
  > php artisan db:seed CmsModuleTableSeeder
```

- **Frontend**: Separate assets path support for different domain. you can configure that in config/hashtagcms.php
- **Backend**: Added Module Props and Module Props langs with view and controller
- **Backend**: Added support for module props copy in site config and in site clone too.
- **Backend**: Fixed in create frontend module.
- **Backend**: added 'headers' column in module table. Will use this field to send header with each module. (implement in next version)
- **API**: Module props added in api results
- **API**: Site props key value is similar to module props

## v1.3.2

- **Backend**: Site copy support
- **Backend**: Logo height can be set via data-props
- **Frontend**: Analytics controller bug fixed on multisite.
- **Frontend**: Asset path fetching based on current site.
- **Frontend**: Fixed 404 issue while working with multsite.

## v1.3.1

- **Frontend**: Fixed few multisite issue.

## v1.3.0

- Optimization
- **Frontend**: Major Code Refactoring
- **Frontend**: Api Code refactor
- **Frontend**: ModuleParser Hook. If you are adding a new module type. You need to add parser for that. Create a class Parser\ModuleParser in app folder and need to create a method to parse module. Say module type is "MenuService"; you need to create a method called "getMenuServiceModule(mixed $module):?array"
- **Backend**: Frontend Module type can be pass through config
- **Backend**: Menu Sorter changes, change id and name field

## v1.2.9

- **Backend**: Fixed content auto update url issue

## v1.2.8

- **Backend**: ModifyHooks Migration table issue fixed

## v1.2.7

- **Backend**: ModifyCategory Migration table issue fixed

## v1.2.6

- **Frontend**: moduleInfo is now passed with each view template.
- **Frontend**: hooks table has now 'direction' column. It can be useful for mobile layout handling.

## v1.2.5

- Blog read_count is now displayed
- You can define a controller name for a category
- Code refactoring. InfoKeeper is now accessible from app()->HashtagCms->getInfoKeeper();

## v1.2.4

- User Model for controller fill-able is now `protected $guarded = array()`;
- **Backend**: Code refactoring in editor.js

## v1.2.3

- Added Rich text editor (tinyMCE)

## v1.2.2

- **Backend**: Added graph for Top categories and Top content in dashboard
- Change TEXT to LONGTEXT of page_content table
  - (ALTER TABLE `page_langs` MODIFY `page_content` LONGTEXT)
- Change TEXT to LONGTEXT of category_langs table
  - (ALTER TABLE `category_langs` MODIFY `content` LONGTEXT)
- Showing read count in category and page listing module.

## v1.2.1

- **Backend**: Add "shared" field in module add/edit
- Blog::getLatestBlog is now generic. Blog can read multiple categories now. look into config/hashtagcms.php
- page addedit.blade limit fix

## v1.2.0

- Added content_source field in page table

## v1.1.9

- Added image upload feature in Content/Blog module
- Code refactor in Content/Blog modules
- Added message if unable to connect mysql

## v1.1.8

- Fixed Site settings issue

## v1.1.7

- Remove VueJs dependency from frontend
- Update security bugs

## v1.1.6

- Fixed Analytic log error
- Font load error fixed

## v1.1.5

- Added Analytical support - read count for each story

## v1.0

### Added

- Headless CMS, Use it as Headless CMS or Bundled, API enabled,
  Admin Panel, Multisite, Multitenant, Multilingual, and oAuth 2.0 enabled.
  The Most powerful, fast, user-friendly and secured platform.
