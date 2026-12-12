<?php

namespace HashtagCms\Core\Context\Resolvers;

use Closure;
use HashtagCms\Core\Context\Contracts\ContextResolver;
use HashtagCms\Core\Context\RequestContext;
use HashtagCms\Core\Utils\CanonicalUrl;

/**
 * Sends a 301 to the page's canonical address when the URL spells the language or platform differently:
 * /en/web/blog -> /blog (both are the defaults), /web/blog -> /blog, /hi/blog -> /hi/web/blog, and /blog/ -> /blog.
 * Only GET and HEAD frontend requests; the admin, the API, the installer and assets never come through here.
 * A request that names its language or platform in an x-lang / x-platform header is left alone. The redirect stays on
 * the request's own host and keeps the query string.
 *
 * Off with HASHTAGCMS_REDIRECT_DEFAULT_PREFIX=false (config hashtagcms.seo.redirect_default_prefix).
 */
class CanonicalRedirectResolver implements ContextResolver
{
    public function resolve(RequestContext $context, Closure $next)
    {
        $target = self::redirectTarget($context);
        if ($target !== null) {
            return redirect()->to($target, 301);
        }

        return $next($context);
    }

    /** Where this request should go instead, or null when it is already at its canonical address. */
    public static function redirectTarget(RequestContext $context): ?string
    {
        if (! config('hashtagcms.seo.redirect_default_prefix', true)) {
            return null;
        }
        $request = $context->request;
        if (! in_array($request->getMethod(), ['GET', 'HEAD'], true)) {
            return null;
        }
        if ($request->header('x-lang') || $request->header('x-platform')) {
            return null;
        }
        $pathInfo = $request->getPathInfo();
        $trailingSlash = $pathInfo !== '/' && str_ends_with($pathInfo, '/');
        if (! $context->foundLangInUrl && ! $context->foundPlatformInUrl && ! $trailingSlash) {
            return null;
        }
        if (! is_array($context->configData) || $context->language === null || $context->platform === null) {
            return null;
        }
        $builder = CanonicalUrl::fromConfig($context->configData, $request);
        if ($builder === null || $builder->defaultLang() === '' || $builder->defaultPlatform() === '') {
            return null;
        }

        // The page part of the URL, as it was typed (the resolvers already took the language and platform off).
        $pagePath = implode('/', array_filter($context->pathSegments, fn ($s) => $s !== ''));
        // Only the prefix is fixed: /en/web/home goes to /home (the canonical link then names /).
        $lang = (string) $context->language['isoCode'];
        $platform = (string) $context->platform['linkRewrite'];
        $expected = $builder->prefix($lang, $platform, $pagePath).($pagePath === '' ? '' : '/'.$pagePath);
        $expected = $expected === '' ? '/' : $expected;
        $current = '/'.trim(preg_replace('#/{2,}#', '/', $pathInfo), '/');
        if ($current === $expected && ! $trailingSlash) {
            return null;
        }

        $query = $request->getQueryString();

        return rtrim($request->getSchemeAndHttpHost().$request->getBaseUrl(), '/').$expected.($query ? '?'.$query : '');
    }
}
