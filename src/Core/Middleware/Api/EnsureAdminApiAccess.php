<?php

namespace HashtagCms\Core\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Restricts private API endpoints (e.g. cache management) to authenticated
 * Staff/Admin users rather than any Sanctum-authenticated Visitor.
 *
 * With a permission (`EnsureAdminApiAccess::class.':clear-cache'`), a Staff user who is not an admin
 * also gets through when one of their roles has that permission. Admins always get through.
 */
class EnsureAdminApiAccess
{
    public function handle(Request $request, Closure $next, ?string $permission = null)
    {
        $user = $request->user();

        if (
            $user === null ||
            $user->user_type === 'Visitor' ||
            (method_exists($user, 'isAdmin') && !$user->isAdmin() && !self::hasPermission($user, $permission))
        ) {
            return response()->json([
                'message' => 'Forbidden. Admin access required.',
                'status' => Response::HTTP_FORBIDDEN,
            ], Response::HTTP_FORBIDDEN);
        }

        return $next($request);
    }

    /**
     * True when one of the user's roles has $permission (e.g. `clear-cache`).
     *
     * @param  \Illuminate\Database\Eloquent\Model  $user
     */
    private static function hasPermission($user, ?string $permission): bool
    {
        if ($permission === null || $permission === '' || !method_exists($user, 'rights') || $user->getKey() === null) {
            return false;
        }

        return in_array($permission, $user->rights(), true);
    }
}
