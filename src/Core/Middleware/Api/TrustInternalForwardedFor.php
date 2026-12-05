<?php

namespace HashtagCms\Core\Middleware\Api;

use Closure;
use HashtagCms\Core\Utils\InternalKey;
use Illuminate\Http\Request;

/**
 * For a caller with the internal key (a frontend in api mode), takes the visitor's IP from X-Forwarded-For, so the
 * throttles that run after it count visitors and not the frontend server. Without the key nothing changes.
 */
class TrustInternalForwardedFor
{
    public function handle(Request $request, Closure $next)
    {
        if (InternalKey::matches($request)) {
            $ip = InternalKey::clientIp($request);
            if ($ip !== null && $ip !== $request->ip()) {
                $request->server->set('REMOTE_ADDR', $ip);
                // Laravel's TrustProxies may already have read the header; drop it so ip() answers REMOTE_ADDR.
                $request->headers->remove(InternalKey::FORWARDED_FOR);
            }
        }

        return $next($request);
    }
}
