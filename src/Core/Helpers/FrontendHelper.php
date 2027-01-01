<?php

if (!function_exists('htcms_get_resource')) {

    /**
     * Get any address under the theme's asset folder, with "?v=<FE_RESOURCE_VERSION>" when a version is set
     */
    function htcms_get_resource(string $resource = ''): string
    {
        $layoutManager = app('HashtagCmsLayoutManager');
        $path = $layoutManager->getResourcePath();
        
        // Use config instead of env directly
        $domain = config('hashtagcms.info.assets_path.base_url') ?? '';
        
        // Remove trailing slash from domain
        $domain = rtrim($domain, '/');
        
        // Clean path and resource slashes
        $path = trim($path, '/');
        $resource = ltrim($resource, '/');

        if ($resource !== '') {
            return \HashtagCms\Core\Utils\AssetVersion::append($domain . '/' . $path . '/' . $resource);
        }

        return '';
    }
}

if (!function_exists('htcms_get_header_menu')) {

    /**
     * Get Header Menu
     */
    function htcms_get_header_menu(string $active = ''): array
    {
        return app('HashtagCms')->getHeaderMenu($active);
    }
}

if (!function_exists('htcms_get_header_menu_html')) {

    /**
     * Get Header Menu
     *
     * @param  array|null  $css
     *                           #[ArrayShape(["item"=>array("li"=>"nav-item", "a"=>"nav-link"),
        "childItem"=>array("li"=>"", "a"=>"dropdown-item"),
        "itemWithChild"=>array("li"=>"nav-item dropdown", "a"=>"nav-link dropdown-toggle", "group"=>"dropdown-menu"),
        "active"=>"active"
    ])]
     */
    function htcms_get_header_menu_html(array $data, ?int $maxLimit = null, ?array $css = null): string
    {
        $maxLimit = ($maxLimit == null) ? -1 : $maxLimit;

        return app('HashtagCms')->getHeaderMenuHtml($data, $maxLimit, $css);
    }
}

if (!function_exists('htcms_get_menu')) {

    /**
     * A menu made in Menu Manager (for example 'header'), in the current language and for the current platform: its
     * published items in order, each with the items inside it. `link` is the path as typed, `url` the address to use
     * in a page ('' when the item has no path). With $page, only the items for that page and those for every page.
     * An item that needs a login is left out for a visitor who is not signed in. Empty when the site has no such
     * menu. A site on the external API gets its menus from the menus API.
     *
     * @return array<int, array<string, mixed>>
     */
    function htcms_get_menu(string $group, ?string $page = null): array
    {
        $isExternal = app('HashtagCms')->useExternalApi();
        $image = fn (string $file): string => $isExternal ? $file : (string) htcms_get_media($file); // the API's are full addresses
        $withUrl = fn (array $item): array => array_merge($item, [
            'url' => str_starts_with($item['link'], '/') ? htcms_get_path($item['link']) : $item['link'],
            'icon' => $image($item['icon']),
            'linkTagImage' => $image($item['linkTagImage']),
        ]);

        try {
            $tree = $isExternal
                ? (new \HashtagCms\Core\Main\MenuLoader())->fromApi((string) htcms_get_site_info('context'),
                    (string) htcms_get_lang_info('isoCode'), (string) htcms_get_platform_info('linkRewrite'))[$group] ?? []
                : \HashtagCms\Models\MenuManager::tree($group, htcms_get_site_id(), htcms_get_language_id(),
                    (int) htcms_get_site_info('langId'), platformId: (int) htcms_get_platform_info('id'));
        } catch (\Illuminate\Database\QueryException $e) {
            // An app updated to 3.1.6 lacks a table until `php artisan migrate` has run; its pages must still open.
            logger()->error('htcms_get_menu: ' . $e->getMessage());

            return [];
        }

        return \HashtagCms\Core\Main\MenuLoader::shown($tree, $withUrl, $page,
            fn (array $item): bool => ! $item['loginRequired'] || auth()->check());
    }
}

if (!function_exists('htcms_get_module_html')) {

    /**
     * The HTML of one of this site's frontend modules, rendered through its theme view as on a page. Empty when there
     * is no such module, when it fails (the reason is in the log), and when the site is loaded from an external API.
     */
    function htcms_get_module_html(string $alias): string
    {
        static $rendering = []; // a module that shows itself, such as a header whose menu has the header in it

        if ($alias === '' || isset($rendering[$alias]) || app('HashtagCms')->useExternalApi()) {
            return '';
        }
        $rendering[$alias] = true;
        try {
            $loader = app('HashtagCms')->moduleLoader();
            $module = $loader->getModuleInfo($alias, false);
            if ($module === null) {
                return '';
            }

            return (string) app('HashtagCms')->layoutManager()->getParsedViewData([
                'id' => $module->id,
                'name' => $module->name,
                'alias' => $module->alias,
                'viewName' => $module->view_name,
                'dataType' => $module->data_type,
                'data' => $loader->getModuleData($module) ?? [],
            ]);
        } catch (\Throwable $e) {
            logger()->error("htcms_get_module_html: $alias: " . $e->getMessage());

            return '';
        } finally {
            unset($rendering[$alias]);
        }
    }
}

if (!function_exists('htcms_parse_string_for_view')) {

    /**
     * Get Header Menu
     */
    function htcms_parse_string_for_view($string = ''): string
    {
        return app('HashtagCmsLayoutManager')->parseStringForView($string);
    }
}

if (!function_exists('findIndexInAssocArray')) {

    /**
     * Find index in associate array
     */
    function findIndexInAssocArray(array $array = [], string $needleKey = '', string $needle = ''): int
    {

        foreach ($array as $index => $item) {
            if (isset($item[$needleKey]) && $item[$needleKey] == $needle) {
                return $index;
            }
        }

        return -1;
    }

}

if (!function_exists('getFormattedDate')) {

    /**
     * Get Formatted Date
     */
    function getFormattedDate(?string $date = null): string
    {
        return ($date != null) ? \Carbon\Carbon::createFromTimestamp(strtotime($date))->fromNow() : '';
    }

}

if (!function_exists('sanitize')) {
    /**
     * Sanitize string
     *
     * @return string|mixed
     */
    function sanitize(string $str = ''): ?string
    {
        $pattern = '/(script.*?(?:\/|&#47;|&#x0002F;)script)/ius';

        return preg_replace($pattern, '', $str) ?? $str;
    }

}

if (!function_exists('htcms_get_domain_path')) {

    /**
     * Get domain path
     */
    function htcms_get_domain_path(string $path = ''): string
    {
        $domain = request()->getSchemeAndHttpHost();
        if ($path == '') {
            return $domain;
        } else {
            $path = ($path == '/') ? '' : $path;
            $fullUrl = $domain . '/' . $path;

            // Remove double slashes except in protocol
            return preg_replace('/([^:])\/{2,}/', '$1/', $fullUrl);
        }
    }

}

if (!function_exists('htcms_get_path')) {

    /**
     * A link to a page of this site in the current language and platform. The default language and platform are
     * left out of it (/blog), any other keeps both (/hi/web/blog): the same address the canonical link names.
     */
    function htcms_get_path(string $path): string
    {
        $layoutManager = app('HashtagCmsLayoutManager');
        $builder = $layoutManager->getCanonicalBuilder();
        $lang = (string) htcms_get_lang_info('isoCode');
        $platform = (string) htcms_get_platform_info('linkRewrite');

        if ($builder !== null && $lang !== '' && $platform !== '') {
            return htcms_get_domain_path(htcms_join_path($builder->prefix($lang, $platform, $path), $path));
        }

        if ($layoutManager->hasLangOrPlatformInUrl()) {
            return htcms_get_domain_path($lang . '/' . $platform . '/' . $path);
        }

        return htcms_get_domain_path($path);
    }

}
if (!function_exists('htcms_get_language_url')) {
    /**
     * Language switcher URL: this page (or $path) in another language, at its canonical address (the default
     * language has no /{lang}/{platform} prefix).
     */
    function htcms_get_language_url(string $isoCode, ?string $path = null): string
    {
        $platform = (string) htcms_get_platform_info('linkRewrite');
        $builder = app('HashtagCmsLayoutManager')->getCanonicalBuilder();
        if ($path === null && $builder !== null && $platform !== '') {
            // The page being viewed (blog/my-post, not just blog), so the switcher keeps the visitor on it.
            $current = (string) app('HashtagCmsInfoLoader')->getInfoKeeper(\HashtagCms\Core\Utils\LayoutKeys::CATEGORY_NAME);
            if ($current !== '') {
                return htcms_get_domain_path($builder->path($isoCode, $platform, $current));
            }
        }
        $path = $path ?? htcms_get_category_info('linkRewrite') ?? '/';
        if ($builder !== null && $platform !== '') {
            return htcms_get_domain_path(htcms_join_path($builder->prefix($isoCode, $platform, $path), $path));
        }

        return htcms_get_domain_path($isoCode . '/' . $platform . '/' . $path);
    }
}

if (!function_exists('htcms_join_path')) {
    /** "hi/web" + "/blog/" -> "hi/web/blog"; "" + "/" -> "/" (no trailing slash, which would be redirected). */
    function htcms_join_path(string ...$parts): string
    {
        $parts = array_filter(array_map(fn ($p) => trim($p, '/'), $parts), fn ($p) => $p !== '');

        return empty($parts) ? '/' : implode('/', $parts);
    }
}

if (!function_exists('htcms_get_canonical_url')) {
    /**
     * This page's canonical URL (what the canonical link in the head names).
     */
    function htcms_get_canonical_url(): string
    {
        return app('HashtagCmsLayoutManager')->getCanonicalUrl();
    }
}

if (!function_exists('htcms_get_js_resource')) {

    /**
     * Get a theme JS address, with "?v=<FE_RESOURCE_VERSION>" when a version is set
     */
    function htcms_get_js_resource(string $path): string
    {
        return \HashtagCms\Core\Utils\AssetVersion::append(app('HashtagCmsLayoutManager')->parseStringForPath("%{js_path}%/$path"));
    }

}

if (!function_exists('htcms_get_css_resource')) {

    /**
     * Get a theme CSS address, with "?v=<FE_RESOURCE_VERSION>" when a version is set
     */
    function htcms_get_css_resource(string $path): string
    {
        return \HashtagCms\Core\Utils\AssetVersion::append(app('HashtagCmsLayoutManager')->parseStringForPath("%{css_path}%/$path"));
    }

}

if (!function_exists('htcms_asset_version')) {

    /**
     * The frontend asset version (FE_RESOURCE_VERSION), or '' when none is set
     */
    function htcms_asset_version(): string
    {
        return \HashtagCms\Core\Utils\AssetVersion::current();
    }

}

if (!function_exists('htcms_get_image_resource')) {

    /**
     * Get a theme image address, with "?v=<FE_RESOURCE_VERSION>" when a version is set
     */
    function htcms_get_image_resource(string $path): string
    {
        return \HashtagCms\Core\Utils\AssetVersion::append(app('HashtagCmsLayoutManager')->parseStringForPath("%{image_path}%/$path"));
    }

}

/***
 *
 * Some Information helpers
 *
 */

if (!function_exists('htcms_get_site_info')) {

    /**
     * Get site info from the request
     */
    function htcms_get_site_info(?string $key = null): string|array|null
    {
        
        return htcms_data_key_or_null(app('HashtagCmsInfoLoader')->getSiteData(), $key);
    }

}

if (!function_exists('htcms_get_site_id')) {

    /**
     * Get site id from the request
     */
    function htcms_get_site_id(): int
    {
        return app('HashtagCmsInfoLoader')->getInfoKeeper('siteId');
    }

}

if (!function_exists('htcms_get_lang_info')) {

    /**
     * Get lang info from the request
     */
    function htcms_get_lang_info(?string $key = null): string|array|null
    {
        return htcms_data_key_or_null(app('HashtagCmsInfoLoader')->getLangData(), $key);
    }

}

if (!function_exists('htcms_data_key_or_null')) {

    /**
     * Get the data or data's value based on key
     */
    function htcms_data_key_or_null(array $data, ?string $key = null): mixed
    {
        if ($key == null) {
            return $data;
        }

        return $data[$key] ?? null;
    }
}

if (!function_exists('htcms_get_language_id')) {

    /**
     * Get Language Id from the request
     */
    function htcms_get_language_id(): int
    {
        return htcms_data_key_or_null(app('HashtagCmsInfoLoader')->getLangData(), 'id');
    }
}

if (!function_exists('htcms_get_platform_info')) {

    /**
     * Get platform info from the request
     */
    function htcms_get_platform_info(?string $key = null): string|array|null
    {
        return htcms_data_key_or_null(app('HashtagCmsInfoLoader')->getPlatformData(), $key);
    }

}

if (!function_exists('htcms_get_category_info')) {

    /**
     * Get category info from the request
     */
    function htcms_get_category_info(?string $key = null): string|array|null
    {
        return htcms_data_key_or_null(app('HashtagCmsInfoLoader')->getCategoryData(), $key);
    }
}

if (!function_exists('htcms_get_category_prop')) {

    /**
     * Get a category property of the current page's category, or $default when the category doesn't have it
     */
    function htcms_get_category_prop(string $name, ?string $default = null): ?string
    {
        return app('HashtagCmsInfoLoader')->getCategoryData()['categoryProps'][$name] ?? $default;
    }
}

if (!function_exists('htcms_get_page_info')) {

    /**
     * Get page info from the request
     */
    function htcms_get_page_info(?string $key = null): string|array|null
    {
        return htcms_data_key_or_null(app('HashtagCmsInfoLoader')->getPageData(), $key);
    }
}

if (!function_exists('htcms_get_breadcrumb')) {

    /**
     * Get breadcrumb info
     *
     * @return array
     */
    function htcms_get_breadcrumb(): array
    {
        $breadcrumb = [];

        // 1. Home
        $breadcrumb[] = [
            'label' => 'Home',
            'path' => htcms_get_path('/'),
            'active' => false
        ];

        $categoryName = htcms_get_category_info('name');
        $categoryLinkRewrite = htcms_get_category_info('linkRewrite');
        
        if (!empty($categoryName)) {
            $breadcrumb[] = [
                'label' => $categoryName,
                'path' => htcms_get_path($categoryLinkRewrite),
                'active' => false
            ];
        }

        $pageName = htcms_get_page_info('name');
        
        if (!empty($pageName)) {
            $breadcrumb[] = [
                'label' => $pageName,
                // The active page doesn't usually need a path, but we can provide it
                'path' => '#', 
                'active' => false
            ];
        }

        // Mark the last item as active
        if (count($breadcrumb) > 0) {
            $breadcrumb[count($breadcrumb) - 1]['active'] = true;
        }

        return $breadcrumb;
    }
}
if (!function_exists('htcms_get_theme_info')) {

    /**
     * Get category info from the request
     */
    function htcms_get_theme_info(?string $key = null): string|array|null
    {
        return htcms_data_key_or_null(app('HashtagCmsInfoLoader')->getThemeData(), $key);
    }
}

if (!function_exists('htcms_get_body_content')) {

    /**
     * Get body content
     */
    function htcms_get_body_content(): string
    {
        return app('HashtagCmsLayoutManager')->getBodyContent();
    }
}

if (!function_exists('htcms_get_header_content')) {

    /**
     * Get header content
     */
    function htcms_get_header_content(bool $reverse = false): string
    {
        $layoutManager = app('HashtagCmsLayoutManager');
        $category = $layoutManager->getMetaObject('category');
        $theme = $layoutManager->getMetaObject('theme');
        $content = ($reverse == true) ? $category['header_content'] . $theme['header_content'] : $theme['header_content'] . $category['header_content'];

        return app('HashtagCmsLayoutManager')->parseStringForPath($content);
    }
}

if (!function_exists('htcms_get_footer_content')) {

    /**
     * Get footer content
     */
    function htcms_get_footer_content(bool $reverse = false): string
    {
        $layoutManager = app('HashtagCmsLayoutManager');
        $category = $layoutManager->getMetaObject('category');
        $theme = $layoutManager->getMetaObject('theme');
        $content = ($reverse == true) ? $theme['footer_content'] . $category['footer_content'] : $category['footer_content'] . $theme['footer_content'];

        return app('HashtagCmsLayoutManager')->parseStringForPath($content);
    }
}

if (!function_exists('htcms_get_header_title')) {

    /**
     * Get header title
     */
    function htcms_get_header_title(): string
    {
        return app('HashtagCmsLayoutManager')->getTitle();
    }
}

if (!function_exists('htcms_get_all_meta_tags')) {

    /**
     * Get all meta as tags
     */
    function htcms_get_all_meta_tags(): string
    {
        return app('HashtagCmsLayoutManager')->getMetaContent();
    }
}

if (!function_exists('htcms_get_shared_data')) {

    /**
     * Get shared module data
     */
    function htcms_get_shared_data(string $module_alias = ''): mixed
    {
        return app('HashtagCms')->getSharedModuleData($module_alias);
    }
}

if (!function_exists('htcms_get_site_props')) {

    /**
     * Get site props for frontend use
     */
    function htcms_get_site_props(bool $asJson = false): string|array
    {
        $categoryInfo = htcms_get_category_info();
        $platformInfo = htcms_get_platform_info();
        $pageInfo = htcms_get_page_info();
        $props = app('HashtagCmsInfoLoader')->getSitePropsDataKeyVal();
        $siteProps = [
            'siteId' => htcms_get_site_id(),
            'siteContext' => htcms_get_site_info('context'),
            'underMaintenance' => htcms_get_site_info('underMaintenance'),
            'language' => htcms_get_lang_info('name'),
            'categoryId' => $categoryInfo['id'],
            'categoryName' => $categoryInfo['name'],
            'categoryLinkRewrite' => $categoryInfo['linkRewrite'],
            'categoryProps' => $categoryInfo['categoryProps'] ?? [],
            'pageId' => $pageInfo['id'] ?? -1,
            'pageLinkRewrite' => $pageInfo['linkRewrite'] ?? '',
            'pageName' => $pageInfo['name'] ?? '',
            'platformId' => $platformInfo['id'],
            'platformName' => $platformInfo['name'],
            'props' => $props,
        ];

        return ($asJson == true) ? json_encode($siteProps) : $siteProps;
    }
}

if (!function_exists('htcms_get_config_data')) {
    /**
     * Get site config data
     */
    function htcms_get_config_data(?string $key = null): mixed
    {
        return app('HashtagCmsInfoLoader')->getConfigData($key);
    }
}

if (!function_exists('htcms_trans')) {
    /**
     * Translate by key
     * Priority: HashtagCms module -> Lang file -> substring after last dot
     *
     * @param string $key
     * @param array|string|null $replace
     * @param string|null $default
     */
    function htcms_trans(string $key, $replace = [], ?string $default = null): string
    {
        if (is_string($replace)) {
            $default = $replace;
            $replace = [];
        }
        $replace = $replace ?? [];

        // Try precise match first
        // e.g., "hashtagcms::file.key" or "auth.failed"
        $str = __($key, $replace);

        // If not found (returns key), and it is a namespaced key
        $isHashtag = str_contains($key, 'hashtagcms::');

        if ($isHashtag && $str === $key) {
            // Try to find in generic lang file by stripping namespace
            // e.g. "hashtagcms::messages.foo" -> "messages.foo" attempting to load from local lang/en
            $keyWithoutNamespace = str_replace('hashtagcms::', '', $key);
            $str = __($keyWithoutNamespace, $replace);
        }

        // If still not found (returns original key or modified key)
        if ($str === $key || (isset($keyWithoutNamespace) && $str === $keyWithoutNamespace)) {
            // Return default if provided
            if ($default !== null) {
                return $default;
            }

            // Fallback: If it has dot, return the part after the last dot
            // "messages.welcome" -> "welcome"
            // "title" -> "title"
            if (str_contains($key, '.')) {
                $str = substr($key, strrpos($key, '.') + 1);
            } else {
                $str = $key;
            }
        }

        return $str;
    }
}

if (!function_exists('____')) {

    /**
     * Alias for htcms_trans
     * 
     * @deprecated Use htcms_trans() instead.
     * @param  string  $key
     */
    function ____(string $key): string
    {
        return htcms_trans($key);
    }
}

if (!function_exists('htcms_get_performance')) {
    /**
     * Get performance metrics
     */
    function htcms_get_performance(?string $key = null): mixed
    {
        $val = app('HashtagCmsInfoLoader')->getPerformance($key);
        if ($key === 'pageRenderTime' && empty($val)) {
            return '%{cms.performance.render_time}%';
        }
        return $val;
    }
}

if (!function_exists('htcms_is_dynamic_content')) {

    /**
     * True when a content string contains Blade/PHP that the bundled Blade frontend must
     * compile (see htcms_render_content). Detects Blade echoes (`{{`, `{!!`), raw `<?php`,
     * and a whitelist of Blade directives — but NOT a bare `@word`, so emails like
     * `name@host` don't trigger a false positive.
     *
     * This is intentionally Blade/PHP-specific: it decides whether to run `Blade::render()`.
     * It must NOT match non-PHP templating (JSP `<% %>`, EL `${}`, etc.) — that content is
     * consumed raw by an external frontend and must never be Blade-compiled. For the admin
     * editor's "edit as raw source" decision (which IS language-agnostic) see
     * htcms_is_raw_source_content() in AdminHelper.
     */
    function htcms_is_dynamic_content(?string $content): bool
    {
        if ($content === null || $content === '') {
            return false;
        }

        return (bool) preg_match(
            '/\{\{|\{!!|<\?php|@(php|if|else|elseif|endif|unless|foreach|for|forelse|while|switch|isset|empty|auth|guest|can|cannot|include|includeIf|component|each|section|yield|extends|csrf|method|error|class|style|checked|selected|disabled|json|lang|props|vite|once|env|production)\b/i',
            $content
        );
    }
}

if (!function_exists('htcms_render_content')) {

    /**
     * Render CMS-authored content that may contain Blade/PHP directives.
     *
     * Content stored in the database (e.g. a page's `page_content`) and printed with
     * `{!! $content !!}` is NOT compiled by Blade — so any `{{ }}`, `@if`, `@foreach`,
     * `@php`, or `<?php ?>` inside it shows up as literal text. This helper runs the
     * string through `Blade::render()` so those directives are actually evaluated.
     *
     * SECURITY: this executes arbitrary PHP embedded in the content. Use it ONLY for
     * content authored by trusted admin/staff. Never pass user-submitted content to it.
     *
     * Resilient by design: content with no Blade/PHP tokens is returned untouched, and
     * any compile/runtime error logs a warning and falls back to the raw content so a
     * single bad snippet can never white-screen the page.
     *
     * @param  string|null  $content  Raw content, typically from the CMS.
     * @param  array<string, mixed>  $data  Variables exposed to the content.
     */
    function htcms_render_content(?string $content, array $data = []): string
    {
        if (blank($content)) {
            return '';
        }

        // Nothing dynamic to compile → return as-is (avoids Blade compilation overhead
        // and temp-file creation for the common case of plain HTML content). Uses the
        // same Blade detector the admin editor consults, so "editor treated it as raw
        // Blade" and "frontend compiled it as Blade" always agree.
        if (!htcms_is_dynamic_content($content)) {
            return $content;
        }

        try {
            return \Illuminate\Support\Facades\Blade::render($content, $data);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::warning('htcms_render_content: failed to render dynamic content — ' . $e->getMessage());

            return $content;
        }
    }
}
