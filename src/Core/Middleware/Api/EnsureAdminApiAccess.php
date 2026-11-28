<?php

namespace HashtagCms\Core\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts private API endpoints (e.g. cache management) to authenticated
 * Staff/Admin users rather than any Sanctum-authenticated Visitor.
 */
class EnsureAdminApiAccess
{
    public function handle(Request $request, Closure $next)
    {
        $user = $request->user();

        if (
            $user === null ||
            $user->user_type === 'Visitor' ||
            (method_exists($user, 'isAdmin') && !$user->isAdmin())
        ) {
            return response()->json([
                'message' => 'Forbidden. Admin access required.',
                'status' => Response::HTTP_FORBIDDEN,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }
}
