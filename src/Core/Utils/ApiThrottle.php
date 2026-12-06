<?php

namespace HashtagCms\Core\Utils;

/**
 * Laravel's throttle:N,M counts per IP across every route that uses it, so analytics pings would use up the contact
 * form's two a minute. Each rule gets its own counter: "throttle:2,1" becomes "throttle:2,1,htcms-contact". A value
 * that already names a prefix, or is not a plain throttle (a named limiter, other middleware), is left as it is.
 */
final class ApiThrottle
{
    /** The middleware for hashtagcmsapi.throttle_{rule}, or $default when that is not set. */
    public static function rule(string $rule, string $default): string
    {
        $value = (string) config('hashtagcmsapi.throttle_' . $rule, $default);
        if (preg_match('/^throttle:\d+(,\d+)?$/', $value)) {
            $value .= (str_contains($value, ',') ? '' : ',1') . ',htcms-' . $rule;
        }

        return $value;
    }
}
