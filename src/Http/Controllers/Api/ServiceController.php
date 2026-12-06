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
     * Placeholder for load-module endpoint
     */
    public function loadModule(): array
    {
        return ['result' => 'will be available in later version'];
    }

    /**
     * Placeholder for load-hook endpoint
     */
    public function loadHook(): array
    {
        return ['result' => 'will be available in later version'];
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
        unset($result['html']);

        return $result;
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
