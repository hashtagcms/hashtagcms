<?php

namespace HashtagCms\Http\Controllers\Api;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use HashtagCms\Models\Site;
use HashtagCms\Core\Main\ServiceLoader;
use HashtagCms\Core\Traits\FeEssential;
use HashtagCms\Core\Utils\RedisCacheManager;
use Symfony\Component\HttpFoundation\Response;
use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Core\Utils\LayoutKeys;
use Illuminate\Support\ViewErrorBag;

class ServiceController extends ApiBaseController
{
    use FeEssential;

    /**
     * Health check endpoint
     */
    public function healthCheck(): array
    {
        return ['result' => 'okay'];
    }

    /**
     * One module of a page: GET service/v1/load-module?site=&lang=&platform=&category=&name=<module alias>.
     * Answers {"module": {id, name, alias, viewName, dataType, data, moduleProps}}.
     * With format=html the answer is the module's HTML alone (text/html), rendered through its theme view as the
     * website renders it. Without format (or with any other value) the answer is the JSON. Errors are always JSON.
     */
    public function loadModule(Request $request): array|JsonResponse|\Illuminate\Http\Response
    {
        $name = (string) $request->input('name', '');
        if ($name === '') {
            return response()->json(['message' => 'Module alias is missing', 'status' => 400], 400);
        }
        $wantsHtml = $this->wantsHtml($request);
        $data = $this->loadPageData($request, $wantsHtml);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        $theme = $data['meta']['theme'] ?? [];
        $modules = $theme['modules'] ?? [];
        foreach ($theme['hooks'] ?? [] as $hook) {
            $modules = array_merge($modules, $hook['modules'] ?? []);
        }
        foreach ($modules as $module) {
            $module = (array) $module;
            if (($module['alias'] ?? null) === $name) {
                if ($wantsHtml) {
                    return $this->htmlResponse($this->withAssets($request, $data['meta'], $this->renderHtml($data, [$module])));
                }

                return $this->withAssetNodes($request, $data['meta'], ['module' => $this->publicModule($module)]);
            }
        }

        return response()->json(['message' => 'Could not find the module alias', 'status' => 404], 404);
    }

    /**
     * One hook of a page with its modules: GET service/v1/load-hook?site=&lang=&platform=&category=&name=<hook alias>.
     * With format=html the answer is the HTML alone (text/html): the hook's modules rendered in order, as the website renders them.
     */
    public function loadHook(Request $request): array|JsonResponse|\Illuminate\Http\Response
    {
        $name = (string) $request->input('name', '');
        if ($name === '') {
            return response()->json(['message' => 'Hook alias is missing', 'status' => 400], 400);
        }
        $wantsHtml = $this->wantsHtml($request);
        $data = $this->loadPageData($request, $wantsHtml);
        if ($data instanceof JsonResponse) {
            return $data;
        }
        foreach ($data['meta']['theme']['hooks'] ?? [] as $hook) {
            $hook = (array) $hook;
            if (($hook['alias'] ?? null) === $name) {
                if ($wantsHtml) {
                    return $this->htmlResponse($this->withAssets($request, $data['meta'], $this->renderHtml($data, $hook['modules'] ?? [])));
                }

                return $this->withAssetNodes($request, $data['meta'], ['hook' => $this->publicHook($hook)]);
            }
        }

        return response()->json(['message' => 'Could not find the hook alias', 'status' => 404], 404);
    }

    /**
     * withCss and withJs (with format=html): the stylesheets and scripts of the theme's and the category's header and
     * footer content go around the module HTML, CSS before it and JS after it, so the HTML can be shown on its own.
     * Only <link rel="stylesheet">, <style> and <script> tags are taken; meta tags and other markup are left out.
     */
    private function withAssets(Request $request, array $meta, string $html): string
    {
        $tags = $this->assetTags($request, $meta);
        $css = implode('', array_map(fn ($tag) => $tag . "\n", $tags['css']));
        $js = implode('', array_map(fn ($tag) => "\n" . $tag, $tags['js']));

        return $css . $html . $js;
    }

    /**
     * withCss and withJs without format=html: the same stylesheets and scripts as "css" and "js" lists beside the
     * module or hook. A stylesheet is {"href": ...}, a script {"src": ...}, and an inline one {"inline": ...}; each
     * also carries the tag's other attributes (media, integrity, type, defer, ...), a bare attribute as true.
     */
    private function withAssetNodes(Request $request, array $meta, array $answer): array
    {
        $tags = $this->assetTags($request, $meta);
        if ($this->flag($request, 'withCss')) {
            $answer['css'] = array_map(fn ($tag) => $this->assetNode($tag, 'href'), $tags['css']);
        }
        if ($this->flag($request, 'withJs')) {
            $answer['js'] = array_map(fn ($tag) => $this->assetNode($tag, 'src'), $tags['js']);
        }

        return $answer;
    }

    /**
     * The stylesheet and script tags of the theme's and the category's header and footer content, in that order:
     * <link rel="stylesheet"> and <style> under "css" (with withCss), <script> under "js" (with withJs).
     */
    private function assetTags(Request $request, array $meta): array
    {
        $tags = ['css' => [], 'js' => []];
        foreach (['theme', 'category'] as $owner) {
            foreach (['headerContent', 'footerContent'] as $part) {
                $content = (string) ($meta[$owner][$part] ?? '');
                if ($this->flag($request, 'withCss')) {
                    preg_match_all('~<link\b[^>]*\brel\s*=\s*["\']?stylesheet\b[^>]*>|<style\b[^>]*>.*?</style\s*>~is', $content, $m);
                    array_push($tags['css'], ...$m[0]);
                }
                if ($this->flag($request, 'withJs')) {
                    preg_match_all('~<script\b[^>]*>.*?</script\s*>~is', $content, $m);
                    array_push($tags['js'], ...$m[0]);
                }
            }
        }

        return $tags;
    }

    /** One tag as a node: its attributes (rel left out), and "inline" for a <style> or a <script> without $urlAttribute. */
    private function assetNode(string $tag, string $urlAttribute): array
    {
        preg_match('~^<([a-z]+)\b([^>]*?)/?>(.*?)(?:</\1\s*>)?$~is', trim($tag), $m);
        $node = [];
        preg_match_all('~([a-zA-Z_:][-a-zA-Z0-9_:.]*)(?:\s*=\s*(?:"([^"]*)"|\'([^\']*)\'|([^\s"\'>]+)))?~', $m[2] ?? '', $attrs, PREG_SET_ORDER);
        foreach ($attrs as $a) {
            $name = strtolower($a[1]);
            if ($name === 'rel') {
                continue;
            }
            // "a", 'a' or a (a bare attribute, such as defer, is true).
            $node[$name] = ! str_contains($a[0], '=') ? true
                : (($a[2] ?? '') !== '' ? $a[2] : ((($a[3] ?? '') !== '') ? $a[3] : ($a[4] ?? '')));
        }
        if (! isset($node[$urlAttribute])) {
            $node = ['inline' => trim($m[3] ?? '')] + $node;
        } else {
            $node = [$urlAttribute => $node[$urlAttribute]] + $node;
        }

        return $node;
    }

    /** The format=html answer: the HTML alone. */
    private function htmlResponse(string $html): \Illuminate\Http\Response
    {
        return response($html, 200)->header('Content-Type', 'text/html; charset=UTF-8');
    }

    /** A flag parameter is on when given with no value or any value but false, 0, no or off. */
    private function flag(Request $request, string $name): bool
    {
        if (! $request->has($name)) {
            return false;
        }

        return ! in_array(strtolower(trim((string) $request->input($name))), ['false', '0', 'no', 'off'], true);
    }

    /** format=html asks load-module and load-hook to add the rendered HTML; anything else keeps the JSON alone. */
    private function wantsHtml(Request $request): bool
    {
        return strtolower((string) $request->input('format', '')) === 'html';
    }

    /**
     * Renders modules through the page's theme views, the way the website does: the page data is handed to the
     * info loader and the layout manager first, so helpers in the views (htcms_get_path, htcms_get_site_info, ...)
     * see the same site, language, platform and category.
     */
    private function renderHtml(array $data, array $modules): string
    {
        $infoLoader = app('HashtagCmsInfoLoader');
        $layoutManager = app('HashtagCmsLayoutManager');
        $meta = $data['meta'];

        $infoLoader->setLoadDataObjectAndEverything($data);
        $infoLoader->setInfoKeeper(LayoutKeys::CONTEXT, $meta['site']['context'] ?? null);
        $infoLoader->setInfoKeeper(LayoutKeys::SITE_ID, $meta['site']['id'] ?? null);
        if (isset($meta['lang']['id'])) {
            $infoLoader->setInfoKeeper(LayoutKeys::LANG_ID, $meta['lang']['id']);
            $infoLoader->setInfoKeeper(LayoutKeys::LANG_ISO_CODE, $meta['lang']['isoCode'] ?? null);
            $infoLoader->setLanguageId((int) $meta['lang']['id']);
        }
        if (isset($meta['platform']['id'])) {
            $infoLoader->setInfoKeeper(LayoutKeys::PLATFORM_ID, $meta['platform']['id']);
            $infoLoader->setInfoKeeper(LayoutKeys::PLATFORM_LINKREWRITE, $meta['platform']['linkRewrite'] ?? null);
        }

        $layoutManager->setFinalObject($data);
        $layoutManager->setThemePath($meta['theme']['directory']);

        // Views may read $errors, which the web middleware shares and the API does not.
        if (! array_key_exists('errors', view()->getShared())) {
            view()->share('errors', new ViewErrorBag());
        }

        $html = '';
        foreach ($modules as $module) {
            $module = (array) $module;
            try {
                $html .= (string) $layoutManager->getParsedViewData($module, $infoLoader->getInfoKeeper());
            } catch (\Throwable $e) {
                // As on the website, a module that fails to render is left out and logged.
                logger()->error('API format=html: module ' . ($module['alias'] ?? '?') . ' failed to render: ' . $e->getMessage());
            }
        }

        return $html;
    }

    /** The module fields load-module and load-hook answer with; the rest (its query, cache and admin settings) stay inside. */
    private const PUBLIC_MODULE_FIELDS = ['id', 'name', 'alias', 'viewName', 'dataType', 'data', 'moduleProps'];

    /** The hook fields load-hook answers with, its modules trimmed like load-module's. */
    private const PUBLIC_HOOK_FIELDS = ['id', 'name', 'alias', 'direction', 'modules'];

    private function publicModule(mixed $module): array
    {
        $module = (array) $module;
        $answer = [];
        foreach (self::PUBLIC_MODULE_FIELDS as $field) {
            $answer[$field] = $module[$field] ?? ($field === 'moduleProps' ? [] : null);
        }

        return $answer;
    }

    private function publicHook(array $hook): array
    {
        $answer = [];
        foreach (self::PUBLIC_HOOK_FIELDS as $field) {
            $answer[$field] = $hook[$field] ?? null;
        }
        $answer['modules'] = array_map(fn ($module) => $this->publicModule($module), $hook['modules'] ?? []);

        return $answer;
    }

    /**
     * The JSON answer for an error thrown while loading. A 4xx keeps its message; anything else is logged and the
     * caller gets a plain 500, because the message of an unexpected error can name tables, classes or SQL.
     */
    private function errorResponse(\Throwable $exception): JsonResponse
    {
        $status = $this->normalizeHttpStatus($exception->getCode());
        if ($status >= 500) {
            logger()->error('API error: ' . $exception->getMessage(), ['exception' => $exception]);

            return response()->json(['message' => 'Internal server error.', 'status' => $status], $status);
        }

        return response()->json(['message' => $exception->getMessage(), 'status' => $status], $status);
    }

    /**
     * Normalize an exception code into a valid HTTP status code.
     */
    private function normalizeHttpStatus(int|string $code): int
    {
        $status = is_numeric($code) ? (int) $code : 0;

        return ($status >= 400 && $status < 600) ? $status : Response::HTTP_INTERNAL_SERVER_ERROR;
    }

    /**
     * Get data for mobile splash screen
     */
    public function siteConfigs(Request $request): array|string|JsonResponse
    {
        $query = $request->all();
        $context = $query['site'] ?? $request->header('x-site');
        $lang = $query['lang'] ?? $request->header('x-lang');
        $platform = $query['platform'] ?? $request->header('x-platform');

        if (empty($context)) {
            return response()->json(['message' => 'Site context is missing.', 'status' => Response::HTTP_BAD_REQUEST], Response::HTTP_BAD_REQUEST);
        }

        $loader = new ServiceLoader();

        $keyParams = array_merge([$context, $lang, $platform], $this->getHeaderCacheKeys($request));
        $prefix = RedisCacheManager::getApiPrefix();
        $key = RedisCacheManager::generateKey($prefix . CacheKeys::SITE_CONFIGS, $keyParams);

        try {
            $ttl = $this->getCacheTTL('cache_load_config_ttl');
            $result = RedisCacheManager::remember($key, function () use ($loader, $context, $lang, $platform) {
                return $loader->allConfigs($context, $lang, $platform);
            }, $ttl);

            if (isset($result['status']) && $result['status'] != 200) {
                RedisCacheManager::forget($key);
                $status = $this->normalizeHttpStatus($result['status']);
                return response()->json($result, $status);
            }
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }

        return $result;

    }

    /**
     * Load data
     *
     * @queryParam $lang language code
     * @queryParam $platform Platform link rewrite
     * @queryParam $category Category link rewrite or id
     */
    public function loadData(Request $request): array|string|JsonResponse
    {

        $query = $request->all();
        $context = $query['site'] ?? $request->header('x-site');
        $lang = $query['lang'] ?? $request->header('x-lang');
        $platform = $query['platform'] ?? $request->header('x-platform');
        $category = $query['category'] ?? $request->header('x-category');
        $microsite = $query['microsite'] ?? $request->header('x-microsite');

        $loader = new ServiceLoader();
        $keyParams = array_merge([$context, $lang, $platform, $category, $microsite], $this->getHeaderCacheKeys($request));
        $prefix = RedisCacheManager::getApiPrefix();
        $key = RedisCacheManager::generateKey($prefix . CacheKeys::LOAD_DATA, $keyParams);

        try {
            $ttl = $this->getCacheTTL('cache_load_data_ttl');
            $result = RedisCacheManager::remember($key, function () use ($loader, $context, $lang, $platform, $category, $microsite) {
                return $loader->loadData($context, $lang, $platform, $category, $microsite);
            }, $ttl);

            if (isset($result['status']) && $result['status'] != 200) {
                RedisCacheManager::forget($key);
                $status = $this->normalizeHttpStatus($result['status']);
                return response()->json($result, $status);
            }
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }

        return $result;
    }

    /**
     * Load data mobile
     *
     * @queryParam $lang language code
     * @queryParam $platform Platform link rewrite
     * @queryParam $category Category link rewrite or id
     */
    public function loadDataMobile(Request $request): array|string|JsonResponse
    {
        return $this->loadPageData($request, false);
    }

    /**
     * The page data load-data-mobile answers with. With $keepHtml the "html" part stays in, for format=html.
     */
    private function loadPageData(Request $request, bool $keepHtml): array|string|JsonResponse
    {

        $query = $request->all();
        $context = $query['site'] ?? $request->header('x-site');
        $lang = $query['lang'] ?? $request->header('x-lang');
        $platform = $query['platform'] ?? $request->header('x-platform');
        $category = $query['category'] ?? $request->header('x-category');
        $microsite = $query['microsite'] ?? $request->header('x-microsite');

        $loader = new ServiceLoader();
        $keyParams = array_merge([$context, $lang, $platform, $category, $microsite], $this->getHeaderCacheKeys($request));
        $prefix = RedisCacheManager::getApiPrefix();
        $key = RedisCacheManager::generateKey($prefix . CacheKeys::LOAD_DATA, $keyParams);

        try {
            $ttl = $this->getCacheTTL('cache_load_data_mobile_ttl');
            // Reusing the same key as loadData since it's the same data source, we just unset html later
            $result = RedisCacheManager::remember($key, function () use ($loader, $context, $lang, $platform, $category, $microsite) {
                return $loader->loadData($context, $lang, $platform, $category, $microsite);
            }, $ttl);

            if (isset($result['status']) && $result['status'] != 200) {
                RedisCacheManager::forget($key);
                $status = $this->normalizeHttpStatus($result['status']);
                return response()->json($result, $status);
            }
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
        if (! $keepHtml) {
            unset($result['html']);
        }

        return $result;
    }
        /**
     * The site's sitemap as data (see SitemapLoader): which pages, on which platform, in which languages, and the
     * defaults a frontend needs to build each address with CanonicalUrl. The frontend's /sitemap.xml uses it when it
     * runs on the external API.
     *
     * @queryParam $site site context
     */
    public function sitemap(Request $request): array|JsonResponse
    {
        $context = $request->query('site') ?? $request->header('x-site');
        if (empty($context)) {
            return response()->json(['message' => 'Site context is missing.', 'status' => Response::HTTP_BAD_REQUEST], Response::HTTP_BAD_REQUEST);
        }
        try {
            $site = Site::where('context', $context)->first();
            if ($site === null) {
                return response()->json(['message' => 'Site not found.', 'status' => Response::HTTP_NOT_FOUND], Response::HTTP_NOT_FOUND);
            }
            $key = RedisCacheManager::generateKey(RedisCacheManager::getApiPrefix() . CacheKeys::SITEMAP, [$context]);

            return RedisCacheManager::remember($key, fn () => (new \HashtagCms\Core\Main\SitemapLoader())->load($site),
                $this->getCacheTTL('cache_sitemap_ttl', 3600));
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

    /**
     * The site's menus from Menu Manager: {"data": {"header": [items], "footer": [items]}}. Items that need a login are
     * included, with loginRequired true.
     *
     * @queryParam $site site context
     * @queryParam $lang language code (the site's default when left out)
     * @queryParam $platform platform link rewrite (the site's default when left out)
     * @queryParam $group only this menu
     * @queryParam $page only the items for this page and those for every page
     */
    public function menus(Request $request): JsonResponse
    {
        $context = (string) ($request->query('site') ?? $request->header('x-site'));
        $lang = $request->query('lang') ?? $request->header('x-lang');
        $platform = $request->query('platform') ?? $request->header('x-platform');
        if ($context === '') {
            return response()->json(['message' => 'Site context is missing.', 'status' => Response::HTTP_BAD_REQUEST], Response::HTTP_BAD_REQUEST);
        }
        $loader = new \HashtagCms\Core\Main\MenuLoader();
        try {
            $key = $loader::cacheKey($context, $lang, $platform);
            $loaded = RedisCacheManager::remember($key, fn () => $loader->load($context, $lang, $platform),
                $this->getCacheTTL('cache_menus_ttl', 3600));
            if (isset($loaded['status'])) {
                RedisCacheManager::forget($key);

                return response()->json($loaded, $this->normalizeHttpStatus($loaded['status']));
            }

            // An object also when there is no menu yet: {} and not [].
            return response()->json(['data' => (object) $loader->answer($loaded, $request,
                $request->query('group') ?: null, $request->query('page') ?: null)]);
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
    }

/**
     * Get Latest Blogs
     * @param Request $request
     * @return array|string|\Illuminate\Http\JsonResponse
     */
    public function blogLatests(Request $request)
    {
        $query = $request->all();
        $context = $query['site'] ?? $request->header('x-site');
        $lang = $query['lang'] ?? $request->header('x-lang');
        $platform = $query['platform'] ?? $request->header('x-platform');
        $limit = $query['limit'] ?? 10;

        $loader = new ServiceLoader();
        try {
            $category = $query['category'] ?? null;
            $keyParams = array_merge([$context, $lang, $platform, $category, $limit], $this->getHeaderCacheKeys($request));
            $prefix = RedisCacheManager::getApiPrefix();
            $key = RedisCacheManager::generateKey($prefix . CacheKeys::BLOG_LATESTS, $keyParams);
            
            $result = RedisCacheManager::remember($key, function () use ($loader, $context, $lang, $platform, $category, $limit) {
                return $loader->blogLatests($context, $lang, $platform, $category, $limit);
            });

            if (is_array($result) && isset($result['status']) && $result['status'] != 200) {
                RedisCacheManager::forget($key);
                return response()->json($result, $this->normalizeHttpStatus($result['status']));
            }

        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
        return $result;
    }



    /**
     * One blog post: GET public/sites/v1/blog/story?site=&lang=&category=&link_rewrite=. 404 when there is none.
     * Not cached here; a frontend in api mode keeps its own copy.
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse|array
     */
    public function blogStory(Request $request)
    {
        $context = $request->input('site') ?? $request->header('x-site');
        $lang = $request->input('lang') ?? $request->header('x-lang');

        $loader = new ServiceLoader();
        try {
            $result = $loader->blogStory((string) $context, $lang, $request->input('category'), $request->input('link_rewrite'));
        } catch (\Throwable $exception) {
            return $this->errorResponse($exception);
        }
        if (is_array($result) && isset($result['status']) && !isset($result['id']) && $result['status'] != 200) {
            return response()->json($result, $this->normalizeHttpStatus($result['status']));
        }

        return response()->json($result);
    }

    /**
     * Get headers for cache key
     * @param Request $request
     * @return array
     */
    private function getHeaderCacheKeys(Request $request): array
    {
        $headers = config('hashtagcmsapi.cache_header_include', []);
        $values = [];
        foreach ($headers as $header) {
            $val = $request->header($header);
            if (!empty($val)) {
                $values[] = $val;
            }
        }
        return $values;
    }

    /**
     * Get Cache TTL from config
     * @param string $configKey
     * @param int $default
     * @return int
     */
    private function getCacheTTL(string $configKey, int $default = 300): int {
        $val = config('hashtagcmsapi.'.$configKey);
        if (empty($val)) {
            return $default;
        }
        // If numeric, assume seconds
        if (is_numeric($val)) {
            return (int)$val;
        }
        
        // Try parsing string (e.g. "4 hours" -> "+4 hours")
        $str = trim($val);
        // Ensure it starts with + or - for strtotime relative parsing if it's just "4 hours"
        if (!str_starts_with($str, '+') && !str_starts_with($str, '-')) {
            $str = "+ " . $str;
        }
        
        $timestamp = strtotime($str);
        if ($timestamp === false) {
            return $default;
        }
        
        // Calculate difference in seconds from now
        $ttl = $timestamp - time();
        return $ttl > 0 ? $ttl : $default;
    }
}
