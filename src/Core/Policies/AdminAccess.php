<?php

namespace HashtagCms\Core\Policies;

use HashtagCms\Models\CmsModule;
use HashtagCms\Models\CmsPermission;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\DB;

/**
 * The admin panel's one permission check. `checkPolicy()`, `$this->can()`, `$this->authorize()`, `@can` in Blade,
 * `$user->can()` and the `#[AdminAction]` mark all end here, so they always agree.
 *
 * In order:
 *  1. no signed-in user: refused;
 *  2. a super admin or admin: allowed;
 *  3. a read-only grant allows only the actions in `hashtagcmsadmin.permissions.readonly_actions` (default read, download);
 *  4. the module must be granted to the user (`cms_permissions`), and the policy for `CmsPermission`
 *     ({@see CmsPolicy}, or your own) must allow the action: the user's role holds it, and a contributor owns the record.
 *
 * Any permission name in the `permissions` table works; nothing has to be added to the code for a new one.
 */
final class AdminAccess
{
    /** Set while a check runs, so the Gate::before hook does not call back into it. */
    private static bool $evaluating = false;

    /** @var array<string, bool>|null */
    private static ?array $permissionNames = null;

    /**
     * Whether the signed-in user may perform `$action` on the current admin module (or on `$module`, a controller name),
     * and on `$resource` when one is given.
     */
    public static function allows(string $action, mixed $resource = null, ?string $module = null): bool
    {
        $user = Auth::user();
        if (! $user) {
            return false;
        }

        $moduleInfo = self::moduleInfo($module);
        if ($moduleInfo['isSuperAdmin']) {
            return true;
        }

        $permission = $moduleInfo['permission'];
        if ($permission === false || $permission === null) {
            Log::warning('[AdminAccess] Denied: module not granted.', ['rights' => $action]);
            return false;
        }

        if (! in_array($action, self::readOnlyActions(), true) && ($permission->readonly ?? 0) == 1) {
            Log::warning('[AdminAccess] Denied: module is read-only.', ['rights' => $action]);
            return false;
        }

        self::$evaluating = true;
        try {
            $allowed = Gate::allows($action, [$permission, $resource]);
        } finally {
            self::$evaluating = false;
        }
        if (! $allowed) {
            Log::warning('[AdminAccess] Denied: policy refused.', ['rights' => $action]);
        }

        return $allowed;
    }

    /**
     * The user's admin flag and their grant on the module: the current request's module, or `$module` by controller name.
     *
     * @return array{isSuperAdmin: bool, permission: mixed}
     */
    public static function moduleInfo(?string $module = null): array
    {
        $user = Auth::user();
        $isSuperAdmin = $user ? $user->isAdmin() : false;

        $requestModule = request()->module_info;
        if ($module === null && isset($requestModule->permission)) {
            return ['isSuperAdmin' => $isSuperAdmin, 'permission' => $requestModule->permission];
        }

        $id = ($module === null) ? ($requestModule?->id ?? 0) : (CmsModule::getInfoByName($module)?->id ?? 0);
        $permission = $isSuperAdmin ? true : ($user ? CmsPermission::has($id, $user->id) : false);

        return ['isSuperAdmin' => $isSuperAdmin, 'permission' => $permission];
    }

    /** Actions a read-only grant still allows. */
    public static function readOnlyActions(): array
    {
        return (array) config('hashtagcmsadmin.permissions.readonly_actions', ['read', 'download']);
    }

    /**
     * Gate::before hook: inside an admin request, a CMS permission name (read, edit, download, ...) asked through
     * `@can`, `$user->can()` or `authorize()` is answered by {@see allows()}, with the first argument as the record.
     * Anything else (other abilities, other users, outside the admin panel) is left to Laravel.
     */
    public static function gateBefore($user, string $ability, array $arguments): ?bool
    {
        if (self::$evaluating || ! request()->attributes->has('module_info')) {
            return null;
        }
        if (! $user || ! Auth::user() || $user->getAuthIdentifier() !== Auth::user()->getAuthIdentifier()) {
            return null;
        }
        if (! self::isPermissionName($ability)) {
            return null;
        }

        return self::allows($ability, $arguments[0] ?? null);
    }

    /** Whether `$ability` is a row of the `permissions` table. */
    public static function isPermissionName(string $ability): bool
    {
        if (self::$permissionNames === null) {
            try {
                self::$permissionNames = Schema::hasTable('permissions')
                    ? array_fill_keys(DB::table('permissions')->whereNull('deleted_at')->pluck('name')->all(), true)
                    : [];
            } catch (\Throwable $e) {
                return false;
            }
        }

        return isset(self::$permissionNames[$ability]);
    }

    /**
     * Whether the signed-in user manages the site `$siteId`: a super admin manages every site, anyone else only the
     * sites assigned to them (the same list as the admin's site switcher). Admin endpoints that take a site id from
     * the request check this, so an admin of one site cannot read or change another.
     */
    public static function canManageSite(mixed $siteId): bool
    {
        $user = Auth::user();
        if ($user === null || $siteId === null || $siteId === '' || !is_numeric($siteId)) {
            return false;
        }

        return \HashtagCms\Models\Site::getSupportedSitesForUser($user->id)->find((int) $siteId) !== null;
    }

    /** Forget the cached permission names (after a permission is added in the same process, and in tests). */
    public static function flush(): void
    {
        self::$permissionNames = null;
    }
}
