<?php

namespace HashtagCms\Core\Utils;

use Illuminate\Http\Request;

/**
 * The API's internal key (config hashtagcmsapi.internal_key): a shared secret that a trusted frontend sends as
 * X-Htcms-Internal-Key. The Java edition uses the same header name.
 */
class InternalKey
{
    public const HEADER = 'X-Htcms-Internal-Key';
    public const FORWARDED_FOR = 'X-Forwarded-For';

    /** True when a key is configured and the request carries it (compared in constant time). */
    public static function matches(Request $request): bool
    {
        $key = trim((string) config('hashtagcmsapi.internal_key', ''));
        if ($key === '') {
            return false;
        }
        $sent = $request->header(self::HEADER);

        return is_string($sent) && hash_equals($key, $sent);
    }

    /**
     * The visitor's IP: the first X-Forwarded-For entry when the caller has the internal key, else the request's IP.
     */
    public static function clientIp(Request $request): ?string
    {
        if (self::matches($request)) {
            $forwarded = (string) $request->header(self::FORWARDED_FOR, '');
            $first = trim(explode(',', $forwarded)[0]);
            if ($first !== '' && filter_var($first, FILTER_VALIDATE_IP)) {
                return $first;
            }
        }

        return $request->ip();
    }
}
