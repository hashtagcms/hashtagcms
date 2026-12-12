<?php

namespace HashtagCms\Core\Middleware\Admin;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

/**
 * A visitor who isn't signed in and opens an admin page goes to the admin's own sign-in page ({admin}/login), and
 * comes back to that page after signing in. A JSON or AJAX call gets 401 instead.
 */
class RedirectGuestToAdminLogin
{
    public function handle(Request $request, Closure $next)
    {
        if (Auth::check()) {
            return $next($request);
        }
        if ($request->expectsJson()) {
            return response()->json(['message' => 'Unauthenticated.'], 401);
        }
        $login = url(rtrim('/' . trim((string) htcms_admin_config('base_path'), '/'), '/') . '/login');
        $back = $request->isMethod('GET') ? '/' . ltrim($request->path(), '/') : null;
        if ($back !== null && $request->getQueryString()) {
            $back .= '?' . $request->getQueryString();
        }

        return redirect($back === null ? $login : $login . '?redirect=' . rawurlencode($back));
    }
}
