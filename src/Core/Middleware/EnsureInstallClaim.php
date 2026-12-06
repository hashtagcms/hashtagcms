<?php

namespace HashtagCms\Core\Middleware;

use Closure;
use HashtagCms\Core\Installer\InstallClaim;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cookie;

/**
 * Lets only the browser that opened /install first run the installer (see {@see InstallClaim}). GET /install gives
 * the claim to the first visitor; any other browser sees a page saying an install is in progress, and its installer
 * calls are refused with 403.
 */
class EnsureInstallClaim
{
    public function handle(Request $request, Closure $next)
    {
        $claim = InstallClaim::make();
        if ($claim->owns($request)) {
            return $next($request);
        }

        $isPage = $request->isMethod('GET') && trim($request->path(), '/') === 'install';
        if ($isPage) {
            $token = $claim->take();
            if ($token !== null) {
                $minutes = max(1, (int) config('hashtagcms.installer.claim_minutes', 30));
                // Long enough to outlive an idle claim; the server decides when the claim lapses.
                Cookie::queue(Cookie::make(InstallClaim::COOKIE, $token, $minutes * 4, rtrim($request->getBasePath(), '/') . '/install', null,
                    $request->isSecure(), true, false, 'strict'));

                return $next($request);
            }

            return response()->view('hashtagcms::installer/claimed', ['message' => InstallClaim::IN_PROGRESS], 423);
        }

        return response()->json(['success' => false, 'error' => InstallClaim::IN_PROGRESS], 403);
    }
}
