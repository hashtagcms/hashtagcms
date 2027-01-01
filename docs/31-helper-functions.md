# Helper Functions Reference

HashtagCMS provides numerous helper functions globally available throughout your application.

## Frontend Helpers

Located in: `src/Core/Helpers/FrontendHelper.php`

### Resource & Paths

#### `htcms_get_resource(string $resource = ''): string`
Get full URL for a resource (uses `MEDIA_URL` from env).

#### `htcms_get_domain_path(string $path = ''): string`
Get full URL including domain for a given path.

#### `htcms_get_path(string $path): string`
A link to `$path` in the current language and platform, by the canonical rule: no prefix in the site's default
language and platform, `/hi/web/...` otherwise (see docs/49).

#### `htcms_get_canonical_url(): string`
The current page's canonical URL (the admin's Meta Canonical when set).

#### `htcms_join_path(string ...$parts): string`
Joins path parts with single slashes and no trailing slash.

#### `htcms_get_js_resource(string $path): string`
Get path for JS file in current theme.

#### `htcms_get_css_resource(string $path): string`
Get path for CSS file in current theme.

#### `htcms_get_image_resource(string $path): string`
Get path for Image file in current theme.

---

### Layout & Content

#### `htcms_get_menu(string $group, ?string $page = null): array`
Since 3.1.6. A menu made in [Menu Manager](51-menu-manager.md), for example `htcms_get_menu('header')`: its published items
with `id`, `name`, `link`, `url`, `child` (the items inside it) and the other fields listed in
[Show a menu in a theme](51-menu-manager.md#show-a-menu-in-a-theme). With `$page`, only the items for that page and those
for every page. Empty when the site has no such menu. On a frontend that uses the external API, the menus come from it.

#### `htcms_get_module_html(string $alias): string`
Since 3.1.6. The HTML of one of the site's modules, rendered through its theme view. Empty when there is no such module.

#### `htcms_get_header_menu(string $active = ''): array`
Get header menu structure as array.

#### `htcms_get_header_menu_html(array $data, ?int $maxLimit = null, ?array $css = null): string`
Get header menu as rendered HTML.

#### `htcms_get_body_content(): string`
Get the main body content for the current page.

#### `htcms_get_header_content(bool $reverse = false): string`
Get the header content HTML.

#### `htcms_get_footer_content(bool $reverse = false): string`
Get the footer content HTML.

#### `htcms_get_header_title(): string`
Get the page title.

#### `htcms_get_all_meta_tags(): string`
Get all SEO meta tags.

#### `htcms_parse_string_for_view(string $string = ''): string`
Parse a string and replace dynamic variables.

---

### Context Information

#### `htcms_get_site_info(?string $key = null): mixed`
Get current Site information.

#### `htcms_get_site_id(): int`
Get current Site ID.

#### `htcms_get_lang_info(?string $key = null): mixed`
Get current Language information.

#### `htcms_get_language_id(): int`
Get current Language ID.

#### `htcms_get_platform_info(?string $key = null): mixed`
Get current Platform information.

#### `htcms_get_category_info(?string $key = null): mixed`
Get current Category information.

#### `htcms_get_category_prop(string $name, ?string $default = null): ?string`
Since 3.1.6. Get the value of one of the current category's [properties](08-categories.md#category-properties) (translated to the current
language if it has a translation), or `$default` when the category doesn't have it.

#### `htcms_get_page_info(?string $key = null): mixed`
Get current Page information.

#### `htcms_get_theme_info(?string $key = null): mixed`
Get current Theme information.

#### `htcms_get_site_props(bool $asJson = false): string|array`
Get all site properties (IDs, names, context) for frontend use (e.g. React/Vue).
Since 3.1.6 it has `categoryProps` too: the current category's [properties](08-categories.md#category-properties).

#### `htcms_get_shared_data(string $module_alias = ''): mixed`
Get data from a shared module.

---

### Utilities

#### `htcms_trans(string $key): string`
Translate a key (Alias for `____($key)`).

#### `sanitize(string $str = ''): ?string`
Sanitize string (removes script tags).

#### `getFormattedDate(?string $date = null): string`
Get human readable date (e.g. "2 hours ago").

#### `htcms_asset_version(): string`
The frontend asset version (`FE_RESOURCE_VERSION`), or `''` when none is set.

#### `htcms_get_language_url(string $isoCode, ?string $path = null): string`
The current page's address in another language, for a language switcher (its canonical address: no prefix for the
site's default language and platform). Without `$path` it is the page being viewed: on `/blog/my-post` it gives
`/hi/web/blog/my-post`. With `$path`, that path in the other language.

#### `htcms_get_breadcrumb(): array`
Breadcrumb of the current category and page.

#### `htcms_get_config_data(?string $key = null): mixed`
The current site's config (the same data as the `site-configs` API, for the site's default language and platform).

#### `htcms_render_content(?string $content, array $data = []): string`
Runs CMS content through `Blade::render()`, so `{{ }}` and `@if` in it work. It runs PHP written in the content: use
it only for content written by trusted staff, never for visitor input. Content with no Blade is returned as it is,
and an error falls back to the raw content (logged).

#### `htcms_is_dynamic_content(?string $content): bool`
Whether content holds Blade or PHP and needs `htcms_render_content()`.

#### `htcms_get_performance(?string $key = null): mixed`
Timing metrics of the current request.

---

## Admin Helpers

Located in: `src/Core/Helpers/AdminHelper.php`

### Configuration & Views

#### `htcms_admin_config(string $key = null, mixed $notCmsInfoObj = null): mixed`
Get admin configuration value.

#### `htcms_admin_view($name, $data = [], $isAjax = false)`
Load an admin view safely.

#### `htcms_admin_get_view_path($name): string`
Get the full view path including theme.

#### `htcms_admin_theme(): string`
Get current admin theme name.

#### `htcms_admin_base_resource(): string`
Get admin resource directory.

#### `htcms_is_view_exist($name): bool`
Check if a view exists.

---

### URLs & Assets

#### `htcms_admin_path(string $name = '', array $queryParams = []): string`
Generate an admin URL path.

#### `htcms_admin_asset(string $url = ''): string`
Get admin asset URL.

#### `htcms_get_media(string $file = ''): string`
Get media file path.

#### `htcms_get_save_path($module_name): string`
Get the 'store' action path for a module.

---

### Session & State

#### `htcms_get_admin_theme()`
The admin theme picked for the session (`modern` by default).

#### `htcms_get_siteId_for_admin()`
Get current active site ID in admin.

#### `htcms_set_siteId_for_admin($id)`
Set current active site ID in admin.

#### `htcms_get_language_id_for_admin()`
Get current language ID in admin.

#### `htcms_set_language_id_for_admin($id)`
Set current language ID in admin.

---

### Utilities

#### `htcms_get_current_date(): \Carbon\Carbon`
Get current date/time as a Carbon instance (timezone-aware).

#### `htcms_get_module_name($module_info): string`
Get singular module name.
