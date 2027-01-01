# Changelog

#v3.1.6 Changes
**Upgrading to 3.1.6**
1. Run `php artisan migrate` (adds `category_props`, `category_category_props` and `category_prop_langs` where they don't exist yet, the new columns of `menu_managers`, and the Category Properties, Category Property Mapping and Menu Manager items in the admin menu).

- **Category Properties**: name/value properties for categories, managed in the admin under Categories > Category Properties. All sites share the properties; each site gives them to its own categories, per platform. A value can be translated, and without a translation the property's own value is used. Categories > Category Property Mapping lists which category has which property on which platform, to add or delete one at a time; a saved row opens as read-only text. Its Map Properties page adds or removes several at once for a category and platform, with the two lists of Site Settings. Site Settings has a Category Properties tab to copy them from another site or remove them. Site Cloner gives the new site's categories the same properties. The load-data API returns them as `meta.category.categoryProps`, and site-configs as two nodes, `categoryProps` (each property once) and `categoryPropsMapping` (which category has which) (new fields; nothing else in the answers changes), and theme views read them with the new `htcms_get_category_prop('bannerColor', 'default')` and page scripts from `_siteProps_.categoryProps` (`htcms_get_site_props()`). New tables `category_props`, `category_category_props` and `category_prop_langs`, models `CategoryProp`, `CategoryCategoryProp` and `CategoryPropLang`. A site that already has its own `category_props` and `category_category_props` tables keeps them and their data: the migrations skip a table that exists. A property that another site uses can't be deleted. Staff who are not super admins see the new items once they are given the right to them. See docs/08-categories.md.
- **Menu Manager**: make the menus of your website in the admin, under Layout > Menu Manager: a header, a footer or any other, with one level of items inside an item, a name per language, publish/unpublish and drag to sort. An item can have an icon, a tag image, a page, a category and a platform, can be for signed-in visitors only, can carry an action and a version for a mobile app, and can show a module instead of a link. Theme views read a menu with the new `htcms_get_menu('header')`, and the HTML of a module with the new `htcms_get_module_html('ALIAS')`. The bundled theme's header shows the `header` menu and its footer the `footer` menu; without one they look as before (the header lists the categories). It uses the `menu_managers` and `menu_manager_langs` tables that every install already has, with new columns (see docs/51-menu-manager.md). New models `MenuManager` and `MenuManagerLang`. Staff who are not super admins see it once they are given the right to it. See docs/51-menu-manager.md.
- **Menus API**: `GET /api/hashtagcms/public/sites/v1/menus` returns the menus made in Menu Manager as `{"data": {"header": [...], "footer": [...]}}`, for apps and headless frontends. `lang`, `platform`, `group` and `page` are optional. Items that need a login are included with `loginRequired: true`, and the frontend decides. The answer is cached (`HASHTAGCMS_CACHE_MENUS_TTL`, one hour) and a change in Menu Manager shows at once. On a site that loads from an external API, `htcms_get_menu()` gets the menus from there (`HASHTAGCMS_MENUS_API`). See docs/30-api-reference.md.
- **Admin assets on `@hashtagcms/admin-ui-kit` 2.1.4**: the left menu is more compact, and only its list scrolls. Collapsed, it shows its groups apart, each under a line with an arrow that closes and opens the group, as the heading does in the open menu. The sort page shows Save also when there is one top-level item. The default `BE_RESOURCE_VERSION` is `010120271200`. If you build the admin assets yourself, update `@hashtagcms/admin-ui-kit` in your `package.json` and build again.
- **Left menu width**: `HASHTAGCMS_ADMIN_LEFT_MENU_WIDTH` in `.env` (`left_menu_width` in `config/hashtagcmsadmin.php`) sets the width of the admin's open left menu, in pixels (`280`) or as a CSS length (`18rem`). Without it the menu is 200px wide. See docs/32-config-reference.md.
- **Install tracking, smaller and optional**: the browser installer counts an install when it finishes, not each time `/install` opens, and sends only the site's name, its address (and whether that is a local one), the version and `edition: php` (HashtagCMS Java sends `java`). A second event says that the installer was opened, with only the edition and version. Session recording and the automatic capture of clicks, forms and page views are gone. The page now says what is sent, and `HASHTAGCMS_INSTALL_TRACKING=false` in `.env` turns it off. See docs/02-installation.md.
- **New command `php artisan cms:start`**: starts the development server on the host and port in `APP_URL` (port 8000 when it has none). See docs/22-console-commands.md.
- **Fix, PostgreSQL**: adding a category, page, blog, country, static module, module property or site from the admin failed (`column "id" does not exist`), and Site Cloner copied no categories, static modules or module properties. The language tables (`*_langs`) have no `id` column, but the insert asked PostgreSQL to return it. Other databases were not affected.
- **Fix, pages in a language they aren't translated to**: `load-data` and the website page answered a 500 error when the category had no text in the requested language, and `site-configs` did when any category or country had none. They now use the text of the site's default language (or of another language, if it has none there either). Translated text is shown as before.
- **Fix, Download**: the Download button of an admin list answered with an error when the first record had no text in the current language, or no related record. It now downloads the CSV with those cells empty.
- **Fix, `npm install` on Linux and Windows**: it stopped with `EBADPLATFORM`, because `package.json` needed a package that exists only for Macs with Apple Silicon (`lightningcss-darwin-arm64`). That package is now optional. It only affected people who build the assets of this repository.

#v3.1.5 Changes
**Upgrading to 3.1.5**
1. Run `php artisan migrate` (adds the `clear-cache` permission).

- **load-module and load-hook can answer HTML**: add `format=html` to `/api/hashtagcms/public/service/v1/load-module` or `load-hook` and the answer is the HTML alone (`text/html`): the module (or the hook's modules) rendered through the theme views as the website renders it. Without `format` the answer is JSON. Same in the Java edition.
- **load-module and load-hook answer only the module or the hook** (breaking): the `meta` node is gone, and a module has only `id`, `name`, `alias`, `viewName`, `dataType`, `data` and `moduleProps` (its SQL `dataHandler`, query, cache and admin settings are no longer sent). A hook has `id`, `name`, `alias`, `direction` and its `modules`. A client that read `meta` from these two endpoints takes it from load-data. Same in the Java edition.
- **`withCss` and `withJs` on load-module and load-hook**: with `format=html`, `withCss=true` adds the stylesheets and `withJs=true` the scripts of the theme's and the category's header and footer content around the HTML (CSS before, JS after). Without `format=html` they add `css` and `js` lists to the JSON instead (`{"href"}`, `{"src"}` or `{"inline"}`, with the tag's other attributes). Same in the Java edition.
- **`clear-cache` permission for the cache API**: the private cache endpoints (`/api/hashtagcms/private/cache/v1/keys`, `clear-all`, `clear-key`, `clear-site-config`, `clear-load-data`) were for admins only. A Staff user whose role has the new `clear-cache` permission can now use them too; admins keep access as before, and visitors still get `403`. The permission is seeded on a new install, and added by a migration on an existing one, given to no role. Same in the Java edition.

#v3.1.4 Changes
**Upgrading to 3.1.4**
Run `php artisan cms:upgrade-check` after `composer update`: it lists which of the steps below your app still needs, with the command for each.
1. Run `php artisan migrate` (adds the nullable `permissions.description` column, the `site_id` foreign keys on `site_user` and `galleries`, and `cms_modules.menu_group`).
2. On Laravel 11 or later, move images uploaded before this release from `storage/app/private/media` to `storage/app/public/media`, and run `php artisan storage:link` if `public/storage` does not exist yet. New installs need neither step.
3. Refresh your app's copy of the admin and installer assets. `composer update` does not replace the files published into `public/assets/hashtagcms`, so without this step the admin keeps the old script and styles, and the new menu sections, Site Cloner progress bars and other admin changes do not show. Since 3.1.3 the admin's `app.js`, `app.css`, `editor.js` and `error-handler.js` and the installer's `installer.js` changed:
   ```
   cp -R vendor/hashtagcms/hashtagcms/public/assets/be/. public/assets/hashtagcms/be/
   cp -R vendor/hashtagcms/hashtagcms/public/assets/installer/. public/assets/hashtagcms/installer/
   ```
   (or `php artisan vendor:publish --tag=hashtagcms.assets --force`, which also overwrites `resources/assets/hashtagcms`, so only use it if you have not edited those files). If you build the admin assets yourself, update `@hashtagcms/admin-ui-kit` to 2.1.3 and rebuild. Then hard-reload the admin page. If you set `BE_RESOURCE_VERSION` in `.env`, run `php artisan cms:version-bump --be`.
4. Until step 1 has run, saving a module in Settings > CMS Modules fails (the form sends the new `menu_group` field).

- **`php artisan cms:upgrade-check`**: after `composer update`, shows what the app still has to do for the new version (HashtagCMS migrations not run, an older copy of the admin or installer assets, an older `@hashtagcms/admin-ui-kit` in an app that builds its own admin, an older `BE_RESOURCE_VERSION`, a missing `public/storage` link, and published admin views that differ from the package), each with the command that fixes it. It changes nothing; `--json` for CI, exit code 1 when something must be done.
- **Admin assets on `@hashtagcms/admin-ui-kit` 2.1.3**: the bundled admin (`public/assets/be`) is built on kit 2.1.3 (menu sections, Site Cloner step lists) and the default `BE_RESOURCE_VERSION` is `131220261300`. The build files that `hashtagcms.assets` publishes for apps that build the admin themselves (`resources/support/package.json` and `webpack.config.js`) now match the package's own: version 3.1.4, kit 2.1.3 (they still named 3.0.4 and 2.0.7), and `config/webpack.themes.json` theme manifests are picked up.
- **HashtagCMS's own menu items under one "HashtagCMS" heading**: a new nullable `cms_modules.menu_group` column names the left menu section a top-level item belongs to. HashtagCMS's own items get `HashtagCMS` (seeder, and the migration for existing installs, which only fills rows that have no group yet), so an app that includes the CMS keeps its own menu items apart: items with no group sit in their own section, under a line; a package or app can set its own group (e.g. `Billing`) to get its own heading. Set it per item in Settings > CMS Modules ("Menu Section"). With no group on any item the menu looks exactly as before. The headings are drawn by `@hashtagcms/admin-ui-kit` 2.1.3 (sections follow the order of their first item). Same in the Java edition.
- **Records HashtagCMS can't run without can't be deleted**: the admin now refuses to delete site 1, user 1, language 1 and platform 1; a site's default language, platform, theme or category; a theme a category still uses; a hook a module placement or a theme still uses; and the core admin modules (Dashboard, Sites, CMS Modules, Authors, Roles, Roles Rights) with the menus that hold them. Each refusal says why; editing is not affected. Before, only the last record of a module (`minResults`) was kept. See "Records that can't be deleted" in docs/16-users-permissions.md.
- **Deleting a site removes its staff links and gallery rows**: `site_user` and `galleries` had no foreign key to `sites`, so a deleted site left those rows behind (every other site table already cascaded). A new migration removes rows that already point at a deleted site, then adds `site_id` foreign keys with ON DELETE CASCADE. Run `php artisan migrate`.
- **Site Settings lists every item on the left again**: admin-ui-kit 2.0.8 had started hiding items already attached to the site from the left (Available) list; 2.1.2 shows the whole list again, as before.
- **Site Cloner shows a background copy's progress**: a copy that runs on the queue used to answer only "Cloning has started in the background ... Status: <url>". The screen now follows the job by itself (every 2 seconds) and shows one bar per step (languages and other links; modules, themes, categories and properties; site defaults; modules for each category): done, running or waiting, then the usual results list. Each step now reports as soon as it finishes (`SiteClonerService::clone()` takes an optional step callback; before, all progress was reported after the whole copy). The status answer (`site/getCloneStatus/{job}`) adds `state`, `done_steps`, `total_steps` and `stages`, the same as the Java edition. Admin assets rebuilt on `@hashtagcms/admin-ui-kit` 2.1.3; default `BE_RESOURCE_VERSION` is now `131220261300`. Each step lists its own rows under its bar (what was copied, what already existed and was left, what failed, in red) with ok/failed counts (`stages[].results`, `ok`, `failed`); PHP keeps its step history (`steps`) in the status answer. Shown by `@hashtagcms/admin-ui-kit` 2.1.3.
- **Admin address is configurable from `.env`**: `HASHTAGCMS_ADMIN_BASE_PATH` (default `admin`) moves the admin panel, e.g. `HASHTAGCMS_ADMIN_BASE_PATH=cms-admin` serves it at `/cms-admin` (sign-in at `/cms-admin/login`) and `/admin` answers 404. Before, it could only be changed by editing the published `config/hashtagcmsadmin.php`. Same as `htcms.admin.prefix` in the Java edition.
- **Admin sign-in page**: the admin has its own sign-in page at `{admin}/login` (default `/admin/login`), like the Java edition, with "Forgot password?" (`{admin}/password/forgot`) and reset (`{admin}/password/reset/{token}`). A guest who opens an admin page goes there and comes back to that page after signing in (it used to go to the website's `/login`); an AJAX/JSON call gets `401`. Only Staff can sign in there (a visitor is told the account can't use the admin); 5 tries a minute per e-mail and address. The reset link is mailed only to Staff, and the form gives the same answer for every e-mail. Sign out posts to `{admin}/logout` (route `admin.logout`). The view is `be/modern/auth/index.blade.php`. New `AdminAuthController`, `AdminResetPassword`, `RedirectGuestToAdminLogin`, `AdminLoginTest`.
- **SEO: one address per page**: `/example` and `/en/web/example` were the same page under two addresses. The site's default language and platform are now left out of every URL (`/example`); another language or platform keeps both (`/hi/web/example`). Any other spelling (`/en/web/example`, `/web/example`, `/hi/example`, a trailing slash) answers a 301 to the canonical address (GET/HEAD only; `HASHTAGCMS_REDIRECT_DEFAULT_PREFIX=false` turns it off). Every page prints `<link rel="canonical">` and, with more than one language, hreflang and x-default links (`HASHTAGCMS_HREFLANG`); a Meta Canonical set in the admin still wins. The load-data API returns them as `meta.canonicalUrl` and `meta.alternates`. A site prop `canonical_base` fixes the base (for a headless frontend or CDN). `htcms_get_path()` and `htcms_get_language_url()` follow the same rule; new `htcms_get_canonical_url()`. New `CanonicalUrl`, `CanonicalRedirectResolver`, `CanonicalUrlTest`. See docs/49.
- **Security / flash message**: the site-wide message box (`<div id='__hashtagcms__'>`) printed its message as HTML, so `/common/test?message=<script>...` ran script on the site (reflected XSS). The message is now escaped, as in the Java edition. A message is plain text; HTML in it shows as text.
- **Theme Body Class**: the modern layout now puts the theme's Body Class on `<body>` (after a festival's class); it used only the festival class, so the setting did nothing. Sites that published the theme views get it by republishing `_layout_/index.blade.php` (it now calls `getBodyCss()`).
- **Frontend: `window.Laravel` removed from the modern layout**: the media paths are now in `window.HashtagCms.configData.media`, where the web SDK's `HashtagCms.AppConfig` reads them (under `window.Laravel` the SDK never found them, so media URLs were not built). Nothing on the frontend read `window.Laravel.csrfToken`; the SDK takes the token from the `csrf-token` meta tag. A custom theme script that read `window.Laravel` should read the meta tag or `window.HashtagCms.configData`. The admin is unchanged. Same in the Java edition.
- **Admin: `window.Laravel` removed**: the admin assets are rebuilt on `@hashtagcms/admin-ui-kit` 2.1.0, which reads the CSRF token and admin config only from `window.HashtagCms` (`csrfToken`, `adminConfig`), so the admin layout no longer sets the deprecated `window.Laravel` block. A custom admin script that read `window.Laravel.csrfToken` or `window.Laravel.adminConfig` should read `window.HashtagCms` instead. Same in the Java edition.
- **Language switcher keeps the page**: on `/blog/my-post` it links to `/hi/web/blog/my-post` (it went to `/hi/web/blog`). `htcms_get_language_url($iso)` without a path now uses the page being viewed. Same in the Java edition.
- **Theme fixes (modern)**: the contact page shows `hello@hashtagcms.org` (was a leftover `hello@oceantheme.example`); `footer.blade.php` no longer ends with a stray closing `</div></footer>`; the blog module links to the blog (it linked to a missing `single-post.html`); a page with no date no longer shows "0 seconds ago". New `RenderParityTest`.
- **Generator tag** is now `<meta name="generator" content="HashtagCMS (https://www.hashtagcms.org/)">` (was `#CMS (...)`), a name that site-detection tools and people can search for; still no version number. Same in the Java edition.
- **Sitemap**: new `/sitemap.xml` with the site's canonical URLs (published, public categories and pages, per language, with `lastmod` and hreflang alternates; pages hidden from listings, needing a login, outside their publish window or marked noindex are left out). `HASHTAGCMS_SITEMAP=false` turns it off; cached `HASHTAGCMS_SITEMAP_CACHE_TTL` minutes. New API `sites/v1/sitemap` (the same list as data), which a frontend on the external API uses for its own `/sitemap.xml` (`HASHTAGCMS_SITEMAP_API`). New `SitemapLoader`, `SitemapXml`, `SitemapController`, `SitemapTest`.
- **Copies choose queue or right now (Site Cloner and language copy)**: under the copy button an admin picks Automatic (default), In the background or Right now, and sees the queue state. The background is used only when `QUEUE_CONNECTION` is a real queue AND a queue worker is running (every `queue:work` loop leaves a heartbeat in the cache); otherwise the copy runs right now and the result says why, so a fresh Laravel 11+ install (`QUEUE_CONNECTION=database`, no worker) never leaves a copy waiting. Default from `HASHTAGCMS_COPY_RUN_MODE` (auto, queue, now). New `RunMode`.
- **Site Cloner runs on the queue**: Site Cloner (`site/cloneSite`) now starts a `CloneSiteJob` through `cloneSiteAsync`. With a real queue (`QUEUE_CONNECTION=database`, `redis`, ...) a worker clones the site and the screen says it started (with the job id and a status link, `site/getCloneStatus/{jobId}`), so a large site never times out the request; with `QUEUE_CONNECTION=sync` it clones during the request and shows the results, as before. Fixed on the way: `cloneSiteAsync`/`getCloneStatus` were not reachable (the trait was not used by SiteController) and answered 500 (missing route name); the progress listeners were never registered, so a queued clone stayed "queued"; the job ran on a `site-cloner` queue a plain `queue:work` never reads (now the default queue, or `HASHTAGCMS_SITE_CLONER_QUEUE`); a worker whose default guard is not the session guard failed with "onceUsingId does not exist". New `SiteCloneQueueTest`.
- **Adding a language**: its content is now copied from the site's default language (it used to be the first language, whatever the site was written in), and the copy really runs on the queue (`ProcessLangCopy` is now queued; before it ran inside the save request while saying "added in the queue"). Run a queue worker, or keep `QUEUE_CONNECTION=sync` to copy during the save. Each table is copied in one transaction, so a retry never leaves a half-copied table.
- **Events and webhooks**: every admin create, update, delete, publish, unpublish and sort fires `CmsDataChanged` (action, resource, id, data, changed `before` values, user, site) after the transaction commits. Listen to it in your own code, or set webhooks (`HASHTAGCMS_WEBHOOK_URL` etc., or `events.webhooks` in `config/hashtagcms.php`) to POST it as signed JSON through the queue, with retries. Same event and body as the Java edition. See docs/48.
- **Festivals**: adding, editing, publishing/unpublishing or deleting a festival now shows on the website at once (the cached site config is cleared; before, only Sort did, so a new festival waited for the cache to expire). The CSS Position field is saved (it was ignored). The Lottie player is drawn only for festivals that have a Lottie file (an image-only festival used to get an empty player), its style uses `z-index` (it wrote `zIndex`, which browsers ignore) and its attributes are quoted. Autoplay, loop, hover, controls and auto-hide read correctly on PostgreSQL (they always came out false). A removed background image no longer leaves an empty `background-image`. Sites that published the theme views get the player fix by republishing `_layout_/lottie.blade.php`. New `FestivalTest`.
- **Finding the site by domain**: a site's Domain now also matches with another port, scheme or a leading `www.` (`www.example.com:8080` finds `example.com`), and so do the keys of the `domains` map in `config/hashtagcms.php`. An install with only one site serves it for any domain, with a warning in the log (once an hour per host). With several sites and no match the page answers 404 "No site matches this domain (host)" instead of a bare 404, and in external API mode instead of a 500. New `SiteHosts`.
- **Security / Seed**: the seeded admin (user 1) no longer ships with the same fixed `remember_token` in every install; it gets a random one.
- **CI**: GitHub Actions run the tests (PHP 8.3 and 8.4), an install check on MySQL, MariaDB, PostgreSQL and SQLite, PHPStan level 5 with Larastan (`phpstan.neon.dist`, existing findings in `phpstan-baseline.neon`), Semgrep, `composer audit`, `npm audit` and dependency review; Dependabot keeps Composer, npm and Actions up to date.
- **Security / Who manages whom (audit v7)**: one rule for people and roles, in the new `StaffRules`: you can only manage people and roles ranked below you (super admin, then admin, then staff, then visitors). An admin can no longer give an admin role, edit or delete an admin or super admin, delete or edit an admin role, or change their own roles, sites, user type or module permissions; nobody can delete their own account; the super admin roles cannot be deleted or renamed. See docs/16 "Who can manage whom".
- **Super admin edits their own account**: a super admin can now change their own roles, sites, user type and module permissions. Only the last super admin is stopped from removing their own super admin role or Staff type, so nobody gets locked out.
- **Security (audit v7)**: Page Manager "remove modules" accepts only its own columns and numbers and checks the site; Page Manager and Gallery check site access on every request; the login page escapes its error message; service modules cannot call cloud metadata or link-local addresses (`HASHTAGCMS_SERVICE_ALLOWED_HOSTS`, `HASHTAGCMS_SERVICE_BLOCK_PRIVATE`); admin search only searches listed columns and never hidden ones.
- **Fixes (audit v7)**: list reordering works on PostgreSQL (no MySQL backticks); a `{year}/{slug}` pattern keeps each value in its own parameter; Gallery reordering no longer crashes; Site Settings "Remove selected" runs in one transaction; the sync queue runs pending retries and survives a job class that no longer exists; external HTTP calls have a timeout.
- **Site cloner on a real queue**: with `QUEUE_CONNECTION=database` or `redis`, a site clone ran in the worker with no signed-in user, so every step was refused and the new site came out empty. The job now acts as the user who asked for it. Its progress events no longer crash on a copied language row.
- **Admin**: `/create` and `/edit/{id}` on modules that have no form (CMS Logs, Contacts, Subscribers, Comments) open the module's list instead of a bare "There is some error" page (Java parity).
- **Lazy loading guard (HashtagCMS models only)**: HashtagCMS turns on Laravel's lazy-loading prevention, but its handler only acts on HashtagCMS's own models (`HashtagCms\...`); your app's models lazy-load as before, and a handler or strict mode your app set up itself keeps working for them. A relation on a HashtagCMS model that was not eager loaded throws in `local` and `testing`, and in production only writes one warning to the log (the relation still loads, the page works). `HASHTAGCMS_PREVENT_LAZY_LOADING=false` turns it off; `HASHTAGCMS_LAZY_LOADING_ACTION` is `auto` (default), `throw` or `log`. New `LazyLoadingGuard` and `LazyLoadingGuardTest`. Admin (every list, form and Site Settings tab and action), frontend and API pages were checked on a fresh install with it throwing: none lazy-loads.

- **Install / Changes to your Laravel app**: Both installers switch `app/Models/User.php` to `HashtagCms\User` and now also comment out Laravel's stock welcome route in `routes/web.php` (it hid the CMS home page). A customised file is left alone. Neither change ever stops an install: when a file is customised, missing or cannot be written (the web server user often cannot write to `app/`), `cms:install` prints the manual step as its last lines and the browser installer shows it on its last page (`/install/save` answers `setupWarnings`). Before, the browser installer only wrote the User model warning to `laravel.log`, and `cms:install` skipped the switch on a re-install and when the tables were already in. New `HostAppSetup`, `AppWelcomeRoute` and `HostAppSetupTest`; in tests the installers get paths that do not exist (`hashtagcms.host_app.user_model`, `hashtagcms.host_app.web_routes`), so they never edit the test app.

- **Security / Installer**: Deleting the `site_installed` site prop reopened `/install`, and finishing it again reset user 1's e-mail and password. The installer now treats the CMS as installed while a site or an admin exists (`InstallState`), and `site_installed` and the other system props cannot be deleted.
- **Admin / Site settings**: "Remove selected" deleted the real modules, themes, categories and props, with no question. It now only detaches them from the site, asks first (with its own "Don't ask again", separate from the row delete), never removes the site's default category or theme or a system prop, and says what it kept and why. Bad input answers 422. Items already on the site no longer show under Available.
- **Admin / Forms**: Validation errors show as a message and point at the field, and the input is kept. An empty password on the author form keeps the current password; an empty date of birth is saved as empty. Domains with a port (`host:port`) match.
- **Logout** is POST only: `GET /logout` shows a sign-out button instead of signing you out, so a link or image on another site cannot sign you out. The frontend header uses a form.
- **Dashboard** tiles follow the user's read rights, and today's count is for the current site.
- **API**: a wrong method or unknown path under the API prefix answers JSON 405 (with `Allow`) or 404. `load-module` and `load-hook` work and answer 400 without a name. Register returns the user resource. A comment needs `category_id`. Newsletter answers "Thank you." for an e-mail already subscribed.
- **Frontend / Dynamic patterns**: A category whose Dynamic Pattern mixes required and optional parts (`{a}/{b?}`) answered 404 when the URL gave both parts. Now only a URL with more parts than the pattern has placeholders is a 404. See docs/08 ("Dynamic Pattern").
- **Languages**: a new language now gets a copy of the content (`Lang::copyLangData` called an undefined method since 2.0).
- **Install / Uploaded images**: Neither installer made the `public/storage` link, so every uploaded image answered 403 until someone ran `php artisan storage:link`. Both installers now make the link. A link or a real folder that is already there is left as it is, and where the link cannot be made the install still finishes and says so in its end-of-install warnings.
- **Admin / Media disk**: Admin uploads go to the `public` disk, which is what `/storage` serves (Laravel 11 and later make the default `local` disk private). Set `HASHTAGCMS_MEDIA_DISK` to use another disk such as `s3`. Upgrade note: images uploaded on Laravel 11+ before this release sit under `storage/app/private/media`; move that folder to `storage/app/public/media`.
- **Frontend / Register**: Invalid input printed a raw JSON error with the controller class name and status 500. The errors now show on the form and the input is kept.
- **Frontend / 404**: An unknown URL showed the bare text "404 Not Found". There is now a 404 page with a link home (`fe/errors/404`); an app with its own `errors.404` view keeps it, and the API still answers JSON.
- **Admin / Refusals**: A refused write answered HTTP 400 with `"status":401` in the body; both are now 403. A read-only user who opens `/create` gets the 403 page instead of an empty form.
- **Admin / Add New**: The button follows the edit right, so a read-only user no longer sees it. CMS Logs has no Add New (logs are written by the system).
- **Admin / No modules granted**: A staff user with a role but no module grant was told only "You don't have permission to access this module" on every page. The message now says an administrator has to grant modules from Users, then Permission.
- **Admin / Menu modules**: `/create` and `/edit` on Settings, Layout, Localization and Pages Manager showed "Whoops! There is some error"; they now go to the module.
- **Admin / CSV**: The download is named `<module>-<date>.csv` (was a bare time stamp).
- **Admin / Roles Rights**: The form has a description field (new nullable `permissions.description` column; run `php artisan migrate`).
- **Tests**: New `QaRound2Test`. Tests that read the seeded data (`AdminPanelBrowserTest`, two others) no longer depend on which test ran before them: they put the seed data and a staff user back when the shared SQLite file was rolled back.
- **Admin assets** rebuilt on `@hashtagcms/admin-ui-kit` 2.0.9 (Add New follows the edit right; Pages Manager says "Nothing to save" when nothing changed; saving a frontend module shows a confirmation); default `BE_RESOURCE_VERSION` is now `071220261430`.

#v3.1.3 Changes
- **Security / Public forms**: The contact form kept only the comment free of script blocks; the name, e-mail and phone were saved as sent, and the admin contacts list shows its cells as HTML, so a visitor could put a link over the whole admin page ("Session expired, sign in again"). Contact, comment and newsletter values are now stored as plain text (tags and script blocks removed; `CommonLogic::plainText()`), in the API and on the frontend. The frontend comment form also saved whatever columns the request sent (`user_id`, `site_id`, ...); it now takes only name, e-mail, comment and the category, page and parent ids, with the site and user taken from the request. A migration removes markup already saved in the name, e-mail and phone of contacts and comments. The Java edition does the same, and `@hashtagcms/admin-ui-kit` 2.0.7 (both themes) no longer lets a list cell carry a fixed-position style, a `data:`/`vbscript:` link or a form (the bundled admin assets in `public/assets/be` are rebuilt on 2.0.7, and the default `BE_RESOURCE_VERSION` moves to `061220261330` so browsers fetch the new admin script; if you set `BE_RESOURCE_VERSION` in `.env`, run `php artisan cms:version-bump --be` after upgrading).
- **API / Throttles**: Laravel's `throttle:N,M` counts per IP across every route, so three analytics pings used up the contact form's limit of two a minute, and newsletter sign-ups counted against the login limit. Each `hashtagcmsapi.throttle_*` rule now has its own counter (`HashtagCms\Core\Utils\ApiThrottle`); a value that names its own prefix or limiter is left as it is.
- **API / Errors**: `load-data` with an unknown platform answered a 500 ("Attempt to read property id on null"); it is now 404 "Platform not found". An unknown site or language is 404 as well (was 400), as the Java edition answers. A parameter sent as an array (`?site[]=x`) gave a 500 page; the public API now answers 400 JSON (middleware `SingleValueParams`). An unexpected error in the service endpoints answers `{"message":"Internal server error.","status":500}` instead of the raw message.
- **API / Cache**: The private `cache/v1/clear-*` routes answer POST only (GET was also accepted, and a GET can be fired by an image tag or a link preview). If a script of yours clears the cache with GET, change it to POST.
- **Admin / Saving**: Saving a record without `backURL` (for example from a script) saved it and then answered `Undefined array key "backURL"`; the admin now falls back to the module's list. A save that fails validation answers 422 JSON to a JSON request (it redirected), and still redirects back with the errors otherwise.
- **Login**: A staff user who signs in on `/login` with no page to return to goes to the admin, as in the Java edition; visitors still go to the home page.
- **Console / Install from the terminal**: `cms:install` can now finish the whole install, with no visit to `/install`: `php artisan cms:install --admin-email=you@example.com` sets the admin, the site's name, title, domain and context, and closes the browser installer. New options `--admin-email`, `--admin-password` (a random one is printed once when left out), `--admin-name`, `--site-name`, `--site-title`, `--site-domain` and `--site-context`. Without `--admin-email` it works as before and points to `/install`; on a site whose tables are in but which is not configured yet, it does only the last step. The browser installer and the command share `InstallSteps::configureSite()`. New `CliInstallFinishTest`.
- **Multi-site / Domain lookup**: A request was served by whichever site matched its domain *or* the `CONTEXT` fallback with the lowest id, so a second site on its own domain could be served as site 1 when `CONTEXT` named site 1. The site with the request's domain now wins, and the context is used only when no site has the domain (`InfoLoader::geSiteInfoByContextAndDomain`). New `SiteLookupByDomainTest`.
- **Console / cms:setup-standalone**: It wrote `HASHTAGCMS_API_HOST`, `HASHTAGCMS_API_TOKEN`, `HASHTAGCMS_API_SECRET` and `HASHTAGCMS_LOAD_MODULE_FROM_DB` to `.env`, which nothing reads, so the standalone frontend still used the local database. It now asks only for the API server's URL and writes `HASHTAGCMS_ENABLE_EXTERNAL_API=true` and `HASHTAGCMS_EXTERNAL_API_BASE_URL`.
- **Config**: The `domains` example in `config/hashtagcms.php` fell back to the context `htcms` and `context` to `hashtagcms`; both now use `hashtagcms`, and the file says what each one is for.
- **Docs for new developers**: The README and docs/02 now say the install works from the terminal or the browser (either one, or both), that there are no default credentials, and that PostgreSQL and SQLite are supported. Removed the `API_SECRET` setting the docs asked for (nothing reads it) and the made-up user limits per "tier": everything in this repository is free, and MongoDB, SSO and Figma are in the separate `hashtagcms-extended` package. The docs index lists every page (34-47 were missing) and has a **Key terms** table (site, context, platform, microsite, hook, module, CMS module, zone, Pages Manager...). docs/15 separates theme hooks from Laravel events (and hooks from zones, which are country groups) and lists every event. The quick start uses the real admin menu names and all seven module types. docs/13 explains the API prefix difference with the Java edition. `docs/README.md` now points to the index, the v3.0.0 release notes moved to `docs/release-notes/`, `hashtagcms/README.md` explains the generator templates, and the unused `mix-manifest.json` is gone.
- **Repository**: Removed two documents that were committed by mistake and did not belong in the package.
- **Security / Admin uploads**: Admin uploads (gallery, media and other file fields) accepted any file type under the name the browser sent, so a `.php` file could be uploaded into public storage. Only image, video, audio, PDF and office files are accepted now (no SVG), going by the extension, and the file is stored under a random name with that extension. Change the list with `HASHTAGCMS_UPLOAD_ALLOWED_EXTENSIONS` (`hashtagcmsadmin.media.allowed_extensions`, comma-separated; empty means the default list). JSON fields take a file whose contents start as JSON. The Java edition uses the same list. See docs/12 ("Allowed file types").
- **Security / Site admins stay on their own sites**: A user granted some sites could still change any site's settings (`site/settings`, `saveSettings`, `removeSettings`, `copySettings`, `getBySite`, `cloneSite`) and add or remove any site's categories (`category/insertCategory`, `deleteCategory`), and `site/getAllSite` listed every site. These now answer 403 "You do not have access to this site." for a site the user may not manage, and the site list shows only the user's sites. A super-admin still has every site. New `AdminAccess::canManageSite()` and `BaseAdminController::siteAccessDenied()`. The Java edition works the same way.
- **Security / Category insert**: `category/insertCategory` wrote whatever columns the request sent into `category_site` and answered a GET. It now takes only the known columns, needs `category_id` and `site_id`, and is a POST (`#[ChangesData]`). `deleteCategory` uses the category's own site when the request sends none, as the admin kit does, and answers 422 without a category.
- **Security / Translate**: `language/translateNow` could be called with GET and by a read-only user, and it took any table name from the request. It is now a POST, needs the edit right, and works only on the language tables (`Lang::getOnlyLangTables()`); 400 when none is left.
- **Security / Admin router**: Helper methods of admin controllers (`infoLog`, `searchData`, `sortNow`, `populate`, `getModuleInfo` and others) could be called as admin URLs. They are now refused, and the list is compared without case, so `INFOLOG` is refused too.
- **Security / clear_cache**: Anyone could add `?clear_cache` to a page URL to clear the site's cached config. It now works only with `APP_DEBUG` on or for a signed-in admin user. The Java edition limits its `?cacheDown=true` the same way.
- **Admin / Gallery upload**: Uploading several files at once in the gallery always failed, because it asked for the frontend's site id, which is empty in the admin. It now uses the admin's site, and needs the edit right (403 for a read-only user).
- **PostgreSQL / Social module**: The seeded Social and Example QueryService modules compared `group_name` with `"SocialLinks"` in double quotes, which PostgreSQL reads as a column name, so both failed there. The seed now uses single quotes, and the migration `2026_12_06_000001_fix_social_module_quotes` fixes installed sites (a module you have edited is left alone).
- **Console / Validators**: `cms:validator` (and the other generators that read a table's columns) used `SHOW COLUMNS`, which works only on MySQL. On SQLite and PostgreSQL they now read the columns through Laravel's schema builder.
- **Docs / Console**: docs/22 listed command aliases that do not exist; they are removed, and `cms:auth` (generates the frontend LoginController and RegisterController) is documented. The quick reference, FAQ, quick start and features pages use the real command names.
- **Tests**: New `AdminSiteAccessAndUploadsTest` for the site checks, category insert and delete, the upload allow-list, gallery upload, `translateNow`, the router's helper list, the Social module quotes, `clear_cache` and the validator on SQLite.
- **Blog latest API**: `sites/v1/blog/latests` (and `Page::getLatestBlog()`) left out a post whose author's user account no longer exists, because it joined `users` with an inner join. It now uses a left join, so the post is listed with an empty `userName`.
- **Cleanup**: Removed the unused `Media` and `MediaLang` models and the empty `MediasTableSeeder`. No migration ever created the `medias` / `media_langs` tables and nothing used them; media is kept in `galleries`. If your own code referenced these models, remove those references.
- **Admin / Module edit**: Editing a frontend module showed its saved flags (SEO module, individual cache, shared, mandatory, live edit) unticked, so saving the module again quietly set them all to 0. Now on `@hashtagcms/admin-ui-kit` 2.0.6, which ticks them from the saved values; the bundled admin assets in `public/assets/be` are rebuilt. If you build the admin assets yourself, update the kit to 2.0.6.
- **API / Comments**: New `GET public/common/v1/comments` (by `category_id` and/or `page_id`, `order` asc or desc) lists a site's comments without e-mail addresses, and `POST public/common/v1/comment` saves one (`name`, `email`, `comment`, `category_id`, `page_id`, `parent_id`; the comment is sanitized). The site comes from `site` or `x-site`. The user comes from a Sanctum bearer token, or from `user_id` when the caller sends the internal key. Throttled by `hashtagcmsapi.throttle_comment` (5 a minute). The Java edition has the same endpoints.
- **API / Password reset**: New `POST public/user/v1/password/forgot` (`email`) and `POST public/user/v1/password/reset` (`email`, `token`, `password`, `password_confirmation`), on Laravel's password broker. `forgot` mails the reset link, or returns the token to a caller with the internal key so that frontend can send its own mail. To anyone else `forgot` gives the same answer whether or not the e-mail is registered, and a refused reset is `INVALID_TOKEN`; only a caller with the internal key is told `INVALID_USER` (422). Throttled by `hashtagcmsapi.throttle_password` (5 a minute).
- **API / Blog story**: New `GET public/sites/v1/blog/story` (`site`, `lang`, `category` with default `blog`, `link_rewrite`) returns one published post with the same keys as `blog/latests`, or 404 "Blog post not found". New `Page::getBlogStory()`; it and `getLatestBlog()` share one query.
- **API / Internal key**: New `HASHTAGCMS_API_INTERNAL_KEY` (`hashtagcmsapi.internal_key`, empty by default) for a trusted frontend such as the Java frontend in api mode, sent as `X-Htcms-Internal-Key`. With it the public API routes take the visitor's IP from `X-Forwarded-For` (middleware `TrustInternalForwardedFor`), so throttles count visitors instead of the frontend server. Without it nothing changes and that header is not believed. Helper `HashtagCms\Core\Utils\InternalKey`.
- **Security / Comments**: The frontend's comment list (`comment/getComments`) returned every column, so anyone could read the commenters' e-mail addresses. It now returns only `id`, `parent_id`, `name`, `comment`, `category_id`, `page_id`, `user_id` and `created_at`, as the comments API does. A list by `category_id` alone was always empty (the code checked `page_id` twice) and now works. An `order` other than `asc` or `desc` is read as `desc` (it gave a 500).
- **Console / Languages**: `cms:language-install` now adds the installed languages to the site (`lang_site`, new `--site-id`, default 1) and updates `sites.lang_count`, so they show up straight away. It used to seed the content only, as the Java edition did not.
- **API / Site config**: `currencies[].conversionRate` and `conversionRateForSite` are numbers (they were strings, as the database returns decimals), as the Java edition sends them.
- **Security / Password reset**: The "forgot password" form (`/password/email`) said "We can't find a user with that e-mail address" for an e-mail that is not registered, so anyone could check who has an account. It now always answers "If that e-mail address is registered, we have e-mailed a password reset link." (`PasswordController::RESET_LINK_MAYBE_SENT`), also when the request is throttled, and the reset form (`/password/update`) answers an unknown e-mail like a bad token.
- **Install order / packages**: `cms:install` ran every migration, packages' included, before the seed, so a package migration that writes rows needing seeded data (such as a permission for user 1) failed the foreign key on a fresh install. `cms:install` and the browser installer now run the app's and core's migrations, then the seed, then the packages' migrations (new `HashtagCms\Core\Installer\InstallSteps`). The browser installer's migrate step runs core migrations only; its seed step then runs the package migrations.
- **Package hook**: New event `HashtagCms\Events\HashtagCmsInstalled`, fired after the seed and the package migrations (`cms:install`, the browser installer's seed step, and the new `php artisan cms:packages-register` for a package added to an installed site). Packages add their admin modules and permissions there; see docs/44 ("When to add modules and permissions"). Listeners must be idempotent.
- **Console / cms:install errors**: Every failure printed "Unable to connect database. Did you change the .env file?", even when the database was fine. Now that hint appears only when the database cannot be reached; a failing step prints its own error and the command's output, each step's exit code is checked, and the command exits with 1 on failure.
- **Frontend flash messages**: A message flashed for the next page (such as "we have e-mailed a password reset link") never showed on a frontend page, because `htcms_set_language_id_for_admin()` saved the session in the middle of the request, which also clears the flash data. It no longer saves the session itself; Laravel saves it at the end of the request as usual.
- **Security / Browser installer**: Before the first install, anyone who reached `/install` could finish it and take the admin account. Now the browser that opens `/install` first owns the install until it finishes: it gets a claim cookie (`htcms_install_claim`; only its hash is kept, in `storage/app/hashtagcms-install.claim`), and every installer step needs it. Anyone who opens `/install` later sees "Installation in progress" (status 423), even if they would fill in the form first. A claim left idle for 30 minutes lapses (`HTCMS_INSTALLER_CLAIM_MINUTES`, `hashtagcms.installer.claim_minutes`), and the new `php artisan cms:install-unlock` frees it at once. New middleware `EnsureInstallClaim` and class `HashtagCms\Core\Installer\InstallClaim`. The Java edition works the same way.
- **Security / Read-only grants**: A module granted to a user as read-only only blocked editing. If the user's role could delete, publish or approve, they still could on that module. A read-only grant now allows read only, and every other action is refused (`Viewer::checkPolicy`). If you gave read-only grants expecting delete or publish to keep working, take the read-only flag off those grants. The Java edition works the same way. New tests in `AdminRbacTest`.
- **Admin / Your own permissions**: Every admin permission check now goes through one place, `HashtagCms\Core\Policies\AdminAccess::allows()`, and so do Laravel's `@can`, `$user->can()` and `$this->authorize()` inside the admin panel (a `Gate::before` hook answers permission names for the current module; other abilities are left to Laravel). New attribute `#[AdminAction('export')]` (`HashtagCms\Core\Attributes\AdminAction`) on an admin controller method: the admin router checks that permission before the method runs (403 when refused). New `$this->can('export', $record)` in admin controllers. New setting `hashtagcmsadmin.permissions.readonly_actions` (default `['read', 'download']`) lists what a read-only grant still allows. See docs/47 ("Adding Your Own Permission"). The Java edition works the same way.
- **Admin / Download permission**: The listing's Download (CSV export) needs the new `download` permission; it needed `read`. The migration `2026_12_06_000000_add_download_permission` adds it on an installed site and gives it to every role that has `read`, and the seed does the same on a new install, so nobody loses it. Untick `download` for a role in Roles rights to stop it downloading. The Download button is hidden from users who may not download.
- **Frontend / Query modules on another database**: a QueryService module now runs its query on the connection named in its Description, as a Query module already did (the name was read and then dropped). A Description that isn't a connection in `config/database.php`, such as a real description, now runs on the default database; before, the query failed and the module came back empty.
- **Admin / Dropdown lists on SQLite and PostgreSQL**: `getEnumValues()` (Author type, Hook direction and other enum lists) gave an empty list on any database but MySQL, so the Author form had no types to pick. It now reads the values from the column's CHECK constraint on SQLite and PostgreSQL. New `EnumValuesTest`.
- **Tests**: New `HeadlessApiEndpointsTest` for the comment, password-reset and blog-story endpoints and the internal key, `FrontendCommentListTest` for the comment list, `InstallClaimTest` for the installer claim, `InstallOrderTest` for a fresh install with a sample package whose migration writes data, and `AdminRbacCustomActionTest` for custom permissions and Download.

#v3.1.2 Changes
- **Admin / Publish toggle**: The publish (and approve) toggle in admin lists failed with `405` since 3.1.1, because `@hashtagcms/admin-ui-kit` 2.0.1 sent it as a `GET`. Now on `@hashtagcms/admin-ui-kit` 2.0.3, which sends it as a `POST` with the CSRF token; the bundled admin assets in `public/assets/be` are rebuilt. If you build the admin assets yourself, update the kit to 2.0.3.
- **Admin / Delete confirm**: "Don't ask again" on the delete confirm was forgotten after every page load or list refresh, so the confirm kept coming back. With `@hashtagcms/admin-ui-kit` 2.0.4 it is remembered for the rest of the browser session (closing the browser brings the confirm back). The bundled admin assets are rebuilt.
- **Admin / Styles**: `resources/assets/be/modern/sass/app.scss` now tells Tailwind to scan the admin UI kit's components and helpers in `node_modules`, so classes used only inside the kit are no longer left out of `css/app.css`. If you keep your own copy of this file, add the same three `@source` lines.
- **Login / Too many redirects**: A signed-in user who opened `/login` was sent to `URL::previous()`, which is `/login` itself after a refresh, a second tab or the back button, so the browser stopped with "too many redirects". The login page is answered by the frontend router, so the `guest` middleware set in `LoginController` never ran. A signed-in user now goes to the `redirect` parameter, the page they first asked for, or the previous page, and never to the login page (home instead). Guests are also no longer sent from the login page to itself when a module on it lists a members-only page.
- **Security / Login**: The `redirect` parameter of the login form only accepts a path on this site. Other hosts, `//host`, `javascript:` and similar now go to the home page (it was an open redirect).
- **Security / Category settings**: `CategoryController::updateIndex()`, `updateThemeAndEtc()` and `updateThemeForAllCategories()` took column names and the site from the request. A staff member with edit rights could change any `category_site` column, or another site's categories (`updateThemeForAllCategories` did not pin the site at all), and `updateIndex()` wrote the posted column names straight into SQL. They now accept only known columns (`CategoryController::CATEGORY_SITE_COLUMNS`; `position` for re-ordering; `theme_id` for "apply to all"), always use the admin's current site, and clear the site config cache. `bulkRawUpdate()` refuses anything that is not a plain column name.
- **Config cache**: `ModuleResource`, `cms:install` and `cms:importdata` read `APP_ENV` / `APP_URL` through `env()`, which returns nothing once the config is cached; they now use `app()->environment()` and `config('app.url')`.
- **Members-only pages**: A page was marked members-only (guests sent to `/login`) when the first row of *any* module on it had `required_login = 1`, so a "latest posts" list whose newest post was members-only locked the home page, the blog index and every page showing that list. Only the page's main (SEO) module, the one that already supplies the page's title and meta, decides it now. A category's own "required login" setting is unchanged. If you lock pages through a module that is not the SEO module, mark that module as the SEO module.
- **External API login**: With `HASHTAGCMS_ENABLE_EXTERNAL_API=true`, a user who signed in through the API was forgotten on the next request unless `config/auth.php` had been changed by hand, so login seemed to do nothing. The web guard's provider is now switched to the session-backed `hashtagcms_external_api` provider at boot when it still uses `eloquent`. Turn it off with `HASHTAGCMS_EXTERNAL_SESSION_USER_PROVIDER=false`.
- **Custom modules**: A Custom module's Data Handler (`Class@method`) could name any class the app can load. New marker interface `HashtagCms\Core\Contracts\CustomModuleHandler`: implement it on your handler classes. With `HASHTAGCMS_CUSTOM_MODULE_STRICT=true` (`hashtagcms.custom_module_strict`) classes without it are refused. It is off in 3.1.x, so existing handlers keep working and a deprecation warning is logged once per class; a later release will turn it on by default. Static, non-public and magic methods are never called. Errors are now logged as errors, not info.
- **Browser installer**: `/install` now works on a fresh app without running `php artisan cms:install` first. Its script was only reachable after the assets were published, so the page did nothing; it is now served from the package until then (`/install/installer.js`). The installer's publish step published nothing from the browser, because the package registered its `vendor:publish` paths only on the command line; it now registers them for that request (`HashtagCmsServiceProvider::registerPublishing()`). The installer and `cms:install` also switch a stock `app/Models/User.php` to `use HashtagCms\User as Authenticatable;` (the manual step in the guide), so the admin opens straight after installing; a customised User model is left alone and a warning is logged.
- **Missing pages**: A frontend address that matches no category was answered with a JSON body and status 200 outside production, and with a 500 "Server Error" in production. It is now a 404 with Laravel's not-found page in every environment.
- **Fresh install**: Opening the site before the installer had run (no tables yet) gave a 500. It now answers "Site is not installed" with a link to `/install`, as it already did once the tables existed.
- **Asset versions**: New `%{version}%` placeholder for theme and category header and footer content, from `FE_RESOURCE_VERSION` (`hashtagcms.fe_resource_version`), e.g. `%{css_path}%/app.css?v=%{version}%`. With no version set the whole `?v=%{version}%` is dropped. `%{img_path}%` is accepted as `%{image_path}%`. `htcms_get_css_resource()`, `htcms_get_js_resource()`, `htcms_get_image_resource()` and `htcms_get_resource()` add `?v=<version>` when one is set; new `htcms_asset_version()`. The Modern theme seed uses it. The admin asset URL parameter is now `v=` (it was misspelled `verions=`).
- **Console**: New `php artisan cms:version-bump [--fe] [--be] [--set=] [--show]` writes a new `FE_RESOURCE_VERSION` and/or `BE_RESOURCE_VERSION` to `.env` (the current date and time by default), re-caches the config if it was cached, and clears the cached load-data API responses.
- **Cleanup**: Removed dead code in `src/`: commented-out code and debug calls (`dd`, `info`, `print_r`) and unused `use` imports. No method or property was removed.
- **Security / npm dependencies**: `npm audit` is clean (it reported 11, 1 critical). `axios` 1.22.0, `vue` and `@vue/compiler-sfc` 3.5.47, `postcss` 8.5.34, `@babel/core` 7.29.17 and `webpack-dev-server` 6.1.0 (not used by the build scripts). The bundled admin, frontend and installer scripts are rebuilt. `resources/support/package.json`, which is published for apps that build their own assets, has the same versions. Now on `@hashtagcms/admin-ui-kit` 2.0.5 (its own dependency fixes; no UI change).
- **Tests**: `AdminChangesNeedPostTest` checks that a `POST` to `publish` reaches the controller; new `LoginRedirectTest`, `AssetVersionTest`, `CategorySettingsColumnsTest`, `MembersOnlyPageTest` and `ExternalApiLoginTest`. `phpunit.xml` now points at `../packages-testing/database/dusk.sqlite` instead of an absolute path on one machine.

#v3.1.1 Changes
- **Security / Admin router**: A method that changes data can no longer run on a `GET` or `HEAD`. The admin router answers `GET`, `POST` and `DELETE` on one address and Laravel checks the CSRF token only on `POST` and `DELETE`, so a link a signed-in staff member clicked could save, delete, copy or grant permissions. New attribute `HashtagCms\Core\Attributes\ChangesData` marks such a method (found on the method or on the one it overrides); `store`, `update`, `destroy`, `delete`, `publish`, `unpublish` and `updateIndex` are covered by name. The router answers `405` with `Allow: POST, DELETE`, decided on the method that will run, so no spelling of the address (`author-`, `Author`) gets round it. Marked: `AuthorController::saveModulePermissions`, `SiteController::{saveSettings,removeSettings,copySettings,cloneSite}`, `AsyncSiteCloning::cloneSiteAsync`, `HomepageController::{saveSettings,removeModules,copyData}`, `CmsmoduleController::createModule`, `GalleryController::uploadFiles`, `CategoryController::{deleteCategory,updateThemeAndEtc,updateThemeForAllCategories}`. The admin UI already sends all of these as `POST`. Add `#[ChangesData]` to your own methods that write; a method that only shows a page (a form, a list) must not carry it.
- **Security / Admin CRUD**: `destroy()` and `publish()` are inherited by every module, so a read-only list or an audit log (`$actionFields = []`, such as the CMS log) could still be made to delete or publish. They now work only if the module offers the action: `delete` in `$actionFields`, or for publishing a `publish_status` column in `$dataFields` (or `publish` in `$actionFields`). A module that declares neither property keeps the old behaviour.
- **Tests**: `tests/Feature/AdminChangesNeedPostTest.php` (no database needed).

#v3.1.0 Changes
- **Security / Installer**: Added `EnsureNotInstalled` middleware guarding all `/install*` routes (`GET /install`, `/install/status`, `POST /install/migrate`, `/install/seed`, `/install/publish`, `/install/save`, `/install/run`) with CSRF protection and database-driven locking via `site_props.site_installed = 1`. Once installed, `GET /install` redirects to `/` and all other installer endpoints return `403`. Also handles fresh databases with `SESSION_DRIVER=database` cleanly before migrations run, and wraps `InstallController::save()` in an atomic transaction with row locking.
- **Security / Admin**: Hardened dynamic admin route dispatch (`web.php`) to block non-public, static, magic, and inherited framework controller methods and replaced regex parameter parsing with `ReflectionParameter` APIs. Changed internal trait helpers (`rawInsert`, `rawDelete`, `rawUpdate`, `bulkUpdateIndex`, `bulkRawUpdate`, `upload`) to `protected`, removed the bypassable `$checkPolicy` URL parameter from `Downloader::download()`, enforced fail-closed RBAC in `CmsModuleInfo` for unregistered controllers, validated site access in `AjaxController::setSiteId()`, and bounded `records_per_page` in `BeMiddleware`.
- **Security / Search**: Allowlisted search operators and validated column/relation names against schema metadata in `AdminBaseModel::searchData()`, and enforced Contributor ownership filtering on relational searches.
- **Security / API**: Added `EnsureAdminApiAccess` middleware on `/private/cache/v1/*` routes so only authenticated Admin/Staff users (not `Visitor` tokens) can list or clear cache; added `POST` support alongside `GET`, validated `site` context against wildcards, revoked Sanctum tokens on `Api\AuthController::logout()`, and added configurable rate limiting (`throttle_login`, `throttle_register`) on API login and registration endpoints.
- **Security / Exceptions**: Validated same-host `Referer` on `PostTooLargeException` redirects and prevented production exception messages from being exposed via `abort(500)`.
- **Bugs & Stability**: Fixed broken `POST /public/common/v1/newsletter|subscribe|configure` routes (`CommonController::newsletter` → `subscribe()` + alias + `throttle_subscribe` fallback), fixed `ServiceController::blogLatests()` returning HTTP 200 and caching 404 error responses, and let `ModelNotFoundException`/`HttpException`/`ValidationException`/`AuthorizationException` bubble properly in the admin dynamic router (`web.php`). Fixed unqualified `HasManyThrough` column selects in `Site::allInfo()` (`category` and `staticmodule`) and `CategoryController::settings()` (`category`), and fixed schema-mismatched relations in `CategoryLang` (`site()`, `theme()`, `prefered()`) and `Category::theme()` so none depend on non-existent columns (`category_langs.site_id`, `category_langs.theme_id`, `themes.theme_id`, `categories.category_id`). Fixed Linux PSR-4 case mismatch (`API\Etag` → `Api\Etag`), fixed `ServiceController` return types and exception HTTP status normalization, unified `RedisCacheManager::getApiPrefix()` for `load-data` cache keys, fixed default `login_api` / `logout_api` URLs in `config/hashtagcms.php`, removed stray `dd($user)` in `LoginController::socialcallback()`, fixed null/initialization issues in `HasCrudOperations::destroy()`, `QueryModuleLoader`, `ModuleLoader` (including duplicate `manipulateModuleData()` call and N+1 `ModuleProp::with('lang')`), `Downloader`, `Api\AuthController::updateProfile()`, and `User`.
- **Architecture & Performance**: Switched per-request bindings in `FeServiceProvider` from `singleton()` to `scoped()` (Octane/multi-request safe), converted all routes in `src/routes/api.php` from Closures to controller arrays for `route:cache` compatibility, skipped boot-time permission DB queries on non-test CLI commands in `AdminServiceProvider`, replaced raw `exit()` calls with proper HTTP responses/exceptions, wrapped `DataLoader::loadConfig()` scope mutations in `try...finally` with configured HTTP timeouts, and gated noisy hot-path `info()` logging behind `debug_logging`.

#v3.0.8 Changes
- **Core / API**: The base API route prefix is now fully configurable via `config/hashtagcmsapi.php` and `.env` (`HASHTAGCMS_API_PREFIX`), allowing custom API endpoint route prefixes.
- **Core / API**: Completely removed `api_secret` requirement across HashtagCMS. Public API endpoints (`/configs/v1/site-configs`, `/sites/v1/load-data`) are now publicly accessible without requiring an `api_secret` parameter or header.
- **Cache Controller**: Removed `api_secret` validation on cache management endpoints; cache clearing actions rely on standard `auth:sanctum` middleware authorization.
- **Config & External Loading**: Removed `api_secrets` array from `config/hashtagcms.php` and removed `api_secret` parameters/headers when loading data from external HashtagCMS instances.

#v3.0.7 Changes
- Frontend: Page content and story teaser/abstract can now contain Blade/PHP template tokens, which are compiled at render time via the new `htcms_render_content()` helper (with a safe fallback to raw content on error). Applies to page body (story view) and story listings.
- Backend: Page add/edit editor now auto-detects template/dynamic content (Blade/PHP, JSP, Twig, Handlebars) and offers an "Edit as raw source" toggle that disables the rich text editor so template tokens are not corrupted on save. Available for both the Full Page Body Content and the Teaser/Abstract fields.
- Core: Added `htcms_is_dynamic_content()` (Blade/PHP detection) and `htcms_render_content()` in FrontendHelper, and `htcms_is_raw_source_content()` (language-agnostic editor default) in AdminHelper.
- Core: Page-read count (`read_count`) increment no longer updates the record's `updated_at`. `AnalyticsLogger::flush()` now increments via the base query builder (`toBase()`) so a page view does not bump the modified timestamp of the page/category.
- Frontend: Pages and categories can now opt out of read-count tracking. Placing `<script>window.__disable_tracking__ = 1;</script>` in a page's or category's `header_content` skips the KPI publish API call for that view, so its `read_count` is not incremented. No migration required — controlled entirely from `header_content`.

#v3.0.6 Changes
- Backend: Updated design and layout. Added collapsible sections for module add/edit forms
- Backend: Site edit default currency selection issue is fixed.
- Frontend: Restricted pages crash issue fix after new laravel update.


#v3.0.5 Changes (after 3.0.0 release)
- **Backend**: Preserve camelCase in toCamelCase and add soft-delete checks to unique validations
- **Frontend**: Add breadcrumb helper.
- Refactored  for better attribute handling and improved security for file input displays.
- Optimized  by replacing base64 encoded generator tags with literal HTML5 meta tags.
- Improved HTML5 compliance by updating meta and link tag closing styles in .
- Performed general code style cleanup and indentation fixes in Modern admin views (category and page) and core helpers.
- Make QueryLogger::enableQueryLog() and getQueryLog() public (were protected but called externally)
- Fix self::getModel() static misuse in searchData() → (new static)->getKeyName()
- Handle ReflectionException in web.php dynamic router with clean 404 when method not found
- Remove unreachable dead code block in searchData() relational branch
- Fix wrong Mockery\Exception import in CategoryController → \Exception
- Replace unescaped {clear clear} with @json() for rolePermissionsMap in addedit.blade.php
- Use injected  instead of request() helper in CmsModuleInfo middleware
- htcms_get_current_date() now returns Carbon::now() for timezone-aware timestamps
- Fix loose Str::contains() == 1 comparisons → proper boolean checks
- Rename pouplate() → populate() in Populator trait and HasCrudOperations
- Fix typo  →  in Common::init()
- Remove redundant  boolean in getFormattedFieldsValue()
- Remove commented-out debug statements across multiple files

#v3.0.0 Changes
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

#v2.0.5 Changes
- **Core Helpers**:
    - **FormHelper**: Modernized with strict types, XSS prevention, and support for dynamic HTML elements via `FormHelper::element()`.
    - **FrontendHelper**: Refactored to use `config()` instead of `env()` for better stability.
    - **Translation**: Optimized translation logic in `htcms_trans` and deprecated `____()`.
    - **Resource Handling**: Enhanced `htcms_get_resource` for robust URL construction and trailing slash handling.

#v2.0.4 Changes
- **Admin View Resolution**: Implemented intelligent view resolution (`getViewNames`) supporting package namespaces (e.g., `hashtagcms-extended::`) and database overrides for listings and edits.
- **Routing Fix**: Admin routes now correctly respect the `base_path` defined in `config/hashtagcmsadmin.php`.
- **Configuration**: Removed unused `base_context`.
- **Module Parsing**: Enhanced `CmsModule` to handle nested URL paths using longest-prefix matching.

#v2.0.3 Changes
- General: Added configurable throttling (Rate Limiting) for critical endpoints:
    - User Profile Update
    - Analytics Publish
    - Contact Form
    - Configuration Form
    - Cache Management
- Documentation: Updated API documentation for cache management and rate limits.

#v2.0.0 Changes
- Few more things to add and why you should move to 2x
- Site copier is event driven
- Removed laravel/ui dependency
- Publish count is event driven
- Multiple refactoring and improvements are added. AdminCrud specially.
- All JS component for cms is now published to npm under @hashtagcms project.
- Improved CmsPolicy
- All large tasks are que/event driven
- Truly headless and can work as Standalone too.


# Version 1.5.2
- Backend: Sort module issue. Id can be string too.
- General: Improved routing and logging
- General: Added import export data command. Example added below.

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
  - php atrisan cms:exportdata
  - php atrisan cms:importdata
- Unique link_rewrite update issue while updating the blog/content when you have multiple platforms enabled; is fixed now.


#v1.5.0 Changes
- Frontend: Added additional middleware support for frontend. You can add your own middleware in config/hashtagcms.php

#v1.5.0 Changes
- Frontend: Added additional middleware support for frontend. You can add your own middleware in config/hashtagcms.php

#v1.4.9 Changes
- Frontend: Added directive support: app()->HashtagCms->layoutManager()->renderStack('scripts')

#v1.4.8 Changes
- General: Fixed route issue

#v1.4.7 Changes
- General: Moved to webpack from laravelmix 

#v1.4.6 Changes
- General: Laravel v12 support

#v1.4.5 Changes
- API: Return expiry and roles, sites in user info

#v1.4.4 Changes
- Backend: Module creator has a typo bug. x was added mistakenly. Fixed.
- Backend: Js module -> Site-wise component has been updated. It is now generic for similar purpose task. 
- General: API bug fixes.

#v1.4.3 Changes
- Laravel 11 support and cleanup

#v1.4.2 Changes
- Backend/Frontend/API: Added festival support. You can add lottie and schedule it.
- API: Added ServiceLater Support. Service url will be passed to view too.
- Core: Added module data modifier
- See how it works:
- Create class/method `App\Parser\ModuleDataModifier` -> `moduleAliasNameMethod($data, $moduleInfo)`
  and manipulate your data and return it. Works for API and views.
- Do not forget to run `php artisan migrate` if you are upgrading.

#1.4.1
- Backend: Export the correct folder (neo) while installing the package
- General: Code cleanup
- General: Added webpack.mix.js while exporting assets

#1.4.0
- Backend: Added command to export register and login controller
- General: Fixed autoload provider. 

#v1.3.9 Changes
- Backend: assets files are in lowercase
- Backend: Showing roles in user listing
- Backend: Fixed some bugs and cleanup

#v1.3.8 Changes
#### Major Update: Please note: This updates needs fresh installation.
- General: Compatible with laravel/framework": "^10.0"
- Backend: Moved from Vue 2 to Vue 3
- Backend: Added gallery module. You can now upload files/images.
- Backend: Added gallery module support with content editor
- Backend: Moved to bootstrap 5.0
- Backend: Improved Smart Copy Paste
- Backend: `direction` column in `hooks` table has default Null value now
- Backend: linked module and live edit bug while adding or editing frontend module
- Backend: Sitewise permission added
- Backend: Dashboard sub-modules data fetching issue on sitewise
- API: Refactored API. Used Resource to make key camelCase. 
- API: modules props are returns as key/value pair
- General: Move Passport to Sanctum for authentication
- Frontend: Frontend can partially work with API. Usefull for microservices architecture.
- Frontend: Moved to bootstrap 5.0

#v1.3.7 Changes
- Backend: Fixed issue while adding category
- Frontend: Minor bug fixes while loading after running a test

#v1.3.6 Changes
- Backend/Frontend: Corrected folder structure for js libraries for future re-usability.
- Backend: Handle multi database in query module.
- Backend: Handle 'resultType=html' in service type. In case you need html from a service.
- Backend: Fixed saving module in PageManager if there is only one platform.
- Backend: Fixed minor issue on image/icon upload in site and theme 

#v1.3.5 Changes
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

#v1.3.4 Changes
- API: Send api header with modules

#v1.3.3 Changes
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
- Frontend: Separate assets path support for different domain. you can configure that in config/hashtagcms.php
- Backend: Added Module Props and Module Props langs with view and controller
- Backend: Added support for module props copy in site config and in site clone too.
- Backend: Fixed in create frontend module.
- Backend: added 'headers' column in module table. Will use this field to send header with each module. (implement in next version)
- API: Module props added in api results
- API: Site props key value is similar to module props

## Version 1.3.2
- Backend: Site copy support
- Backend: Logo height can be set via data-props
- Frontend: Analytics controller bug fixed on multisite. 
- Frontend: Asset path fetching based on current site. 
- Frontend: Fixed 404 issue while working with multsite. 

## Version 1.3.1
- Frontend: Fixed few multisite issue.

## Version 1.3.0
- Optimization
- Frontend: Major Code Refactoring
- Frontend: Api Code refactor
- Frontend: ModuleParser Hook. If you are adding a new module type. You need to add parser for that. Create a class Parser\ModuleParser in app folder and need to create a method to parse module. Say module type is "MenuService"; you need to create a method called "getMenuServiceModule(mixed $module):?array"
- Backend: Frontend Module type can be pass through config
- Backend: Menu Sorter changes, change id and name field


## Version 1.2.9
- Backend: Fixed content auto update url issue

## Version 1.2.8
- Backend: ModifyHooks Migration table issue fixed

## Version 1.2.7
- Backend: ModifyCategory Migration table issue fixed

## Version 1.2.6
- Frontend: moduleInfo is now passed with each view template.
- Frontend: hooks table has now 'direction' column. It can be useful for mobile layout handling.  

## Version 1.2.5
- Blog read_count is now displayed
- You can define a controller name for a category
- Code refactoring. InfoKeeper is now accessible from app()->HashtagCms->getInfoKeeper();


## Version 1.2.4
- User Model for controller fill-able is now `protected $guarded = array()`;
- Backend: Code refactoring in editor.js


## Version 1.2.3
- Added Rich text editor (tinyMCE)

## Version 1.2.2
- Backend: Added graph for Top categories and Top content in dashboard
- Change TEXT to LONGTEXT of page_content table 
  - (ALTER TABLE `page_langs` MODIFY `page_content` LONGTEXT)
- Change TEXT to LONGTEXT of category_langs table 
  - (ALTER TABLE `category_langs` MODIFY `content` LONGTEXT)
- Showing read count in category and page listing module.  


## Version 1.2.1
- Backend: Add "shared" field in module add/edit
- Blog::getLatestBlog is now generic. Blog can read multiple categories now. look into config/hashtagcms.php 
- page addedit.blade limit fix

## Version 1.2.0
- Added content_source field in page table

## Version 1.1.9
- Added image upload feature in Content/Blog module
- Code refactor in Content/Blog modules
- Added message if unable to connect mysql

## Version 1.1.8
- Fixed Site settings issue

## Version 1.1.7
- Remove VueJs dependency from frontend 
- Update security bugs

## Version 1.1.6
- Fixed Analytic log error
- Font load error fixed 

## Version 1.1.5
- Added Analytical support - read count for each story

## Version 1.0

### Added
- Headless CMS, Use it as Headless CMS or Bundled, API enabled, 
  Admin Panel, Multisite, Multitenant, Multilingual, and oAuth 2.0 enabled.
  The Most powerful, fast, user-friendly and secured platform.
