<?php

namespace HashtagCms\Core\Policies;

use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Who may manage which people and roles in the admin panel. One rule: you can only manage people and roles
 * ranked below you.
 *
 * Ranks: 3 super admin (role super-admin or super-duper-admin), 2 admin (role admin), 1 staff (any other role, or
 * user type Staff), 0 everyone else (visitors). A role's rank is 3, 2 or 1 by the same names.
 *
 *  - A super admin manages everyone and every role, themselves included: they may change their own roles, sites,
 *    user type and module permissions. The one exception keeps the panel reachable: the last super admin cannot
 *    give up their own super admin role or Staff type. Nobody may delete their own account, and the super admin
 *    roles can be neither deleted nor renamed.
 *  - Everyone else may not change their own roles, sites, user type or module permissions.
 *  - Anyone else may manage a person only when that person's rank, before and after the change, is below their
 *    own, and every site of that person is a site they manage. They may give only roles ranked below their own,
 *    and only sites they manage.
 *  - Anyone else may create, edit or delete a role only when its rank, before and after a rename, is below their
 *    own. So an admin manages the staff roles; only a super admin touches the admin roles.
 *
 * The Author and Role modules still need their usual edit/delete rights first: these rules only narrow them.
 * Java: org.hashtagcms.admin.service.StaffRules.
 */
final class StaffRules
{
    public const RANK_NONE = 0;
    public const RANK_STAFF = 1;
    public const RANK_ADMIN = 2;
    public const RANK_SUPER = 3;

    /** Role names that make a user a super admin (RoleManager::isSuperAdmin). */
    public const SUPER_ROLES = ['super-admin', 'super-duper-admin'];

    /** Role names that make a user an admin (RoleManager::isAdmin). */
    public const ADMIN_ROLES = ['admin'];

    public static function roleRank(?string $name): int
    {
        $name = strtolower(trim((string) $name));
        if (in_array($name, self::SUPER_ROLES, true)) {
            return self::RANK_SUPER;
        }
        if (in_array($name, self::ADMIN_ROLES, true)) {
            return self::RANK_ADMIN;
        }

        return self::RANK_STAFF;
    }

    /** The highest rank among these role names, or 0 when there are none. */
    public static function rankOfRoles(iterable $roleNames): int
    {
        $rank = self::RANK_NONE;
        foreach ($roleNames as $name) {
            $rank = max($rank, self::roleRank($name));
        }

        return $rank;
    }

    public static function userRank(?Model $user): int
    {
        if ($user === null) {
            return self::RANK_NONE;
        }
        $rank = self::rankOfRoles($user->roles()->pluck('name')->all());
        if ($rank === self::RANK_NONE && ($user->user_type ?? null) === 'Staff') {
            $rank = self::RANK_STAFF;
        }

        return $rank;
    }

    /**
     * Why $actor may not save this person, or null when allowed. $target is null for a new person. $roleIds and
     * $siteIds are the new roles and sites, or null when they are not being changed; $userType the new user type.
     */
    public static function userSaveDenied(Model $actor, ?Model $target, ?array $roleIds, ?array $siteIds, ?string $userType = null): ?string
    {
        $actorRank = self::userRank($actor);
        $self = $target !== null && (int) $target->id === (int) $actor->id;
        if ($self) {
            $typeChanges = $userType !== null && $userType !== $target->user_type;
            if ($actorRank === self::RANK_SUPER) {
                return self::lastSuperAdminDenied($actor, $roleIds, $typeChanges ? $userType : $target->getAttribute('user_type'));
            }
            // Your own name, e-mail and password, yes; your own roles, sites and type, no.
            if ($roleIds !== null || $siteIds !== null || $typeChanges) {
                return 'You cannot change your own roles, sites or user type.';
            }

            return null;
        }

        if ($actorRank === self::RANK_SUPER) {
            return null;
        }

        if ($target !== null && ($denied = self::manageDenied($actor, $actorRank, $target)) !== null) {
            return $denied;
        }

        $newRoleNames = $roleIds !== null
            ? Role::whereIn('id', $roleIds)->pluck('name')->all()
            : ($target !== null ? $target->roles()->pluck('name')->all() : []);
        if (self::rankOfRoles($newRoleNames) >= $actorRank) {
            return $actorRank >= self::RANK_ADMIN
                ? 'Only a super admin can give admin roles.'
                : 'You can only give roles ranked below your own.';
        }
        $type = $userType ?? ($target->user_type ?? null);
        if (self::rankOfRoles($newRoleNames) === self::RANK_NONE && $type === 'Staff' && self::RANK_STAFF >= $actorRank) {
            return 'You can only manage people ranked below you.';
        }

        foreach ((array) $siteIds as $siteId) {
            if (! AdminAccess::canManageSite($siteId)) {
                return 'You can only give sites you manage.';
            }
        }

        return null;
    }

    /** Why $actor may not delete $target, or null when allowed. */
    public static function userDeleteDenied(Model $actor, Model $target): ?string
    {
        if ((int) $target->id === (int) $actor->id) {
            return 'You cannot delete your own account.';
        }
        $actorRank = self::userRank($actor);
        if ($actorRank === self::RANK_SUPER) {
            return null;
        }

        return self::manageDenied($actor, $actorRank, $target);
    }

    /** Why $actor may not change $target's module permissions, or null when allowed. */
    public static function modulePermissionsDenied(Model $actor, Model $target): ?string
    {
        $actorRank = self::userRank($actor);
        if ($actorRank === self::RANK_SUPER) {
            return null;
        }
        if ((int) $target->id === (int) $actor->id) {
            return 'You cannot change your own permissions.';
        }

        return self::manageDenied($actor, $actorRank, $target);
    }

    /**
     * A super admin editing their own account: refused only when they are the last super admin and the change would
     * take away their super admin role or their Staff type, which would leave nobody able to run the panel.
     */
    private static function lastSuperAdminDenied(Model $actor, ?array $roleIds, ?string $newType): ?string
    {
        $keepsSuperRole = $roleIds === null
            || self::rankOfRoles(Role::whereIn('id', $roleIds)->pluck('name')->all()) === self::RANK_SUPER;
        $staysStaff = $newType === null || $newType === 'Staff';
        if ($keepsSuperRole && $staysStaff) {
            return null;
        }
        $others = $actor::query()
            ->where('id', '<>', $actor->id)
            ->where('user_type', 'Staff')
            ->whereHas('roles', fn ($q) => $q->whereIn(DB::raw('LOWER(name)'), self::SUPER_ROLES))
            ->exists();

        return $others ? null
            : 'You are the only super admin, so you cannot remove your own super admin role or Staff type. Make someone else a super admin first.';
    }

    /** Why $actor may not create (when $existing is null) or save this role under $newName, or null when allowed. */
    public static function roleSaveDenied(Model $actor, ?Role $existing, string $newName): ?string
    {
        if ($existing !== null && self::roleRank($existing->name) === self::RANK_SUPER
            && strtolower(trim($newName)) !== strtolower(trim((string) $existing->name))) {
            return 'The super admin role cannot be renamed.';
        }
        $actorRank = self::userRank($actor);
        if ($actorRank === self::RANK_SUPER) {
            return null;
        }
        if ($existing !== null && self::roleRank($existing->name) >= $actorRank) {
            return $actorRank >= self::RANK_ADMIN
                ? 'Only a super admin can edit an admin role.'
                : 'You can only change roles ranked below your own.';
        }
        if (self::roleRank($newName) >= $actorRank) {
            return $actorRank >= self::RANK_ADMIN
                ? 'Only a super admin can create or rename a role to '.trim($newName).'.'
                : 'You can only change roles ranked below your own.';
        }

        return null;
    }

    /** Why $actor may not delete $role, or null when allowed. */
    public static function roleDeleteDenied(Model $actor, Role $role): ?string
    {
        if (self::roleRank($role->name) === self::RANK_SUPER) {
            return 'The super admin role cannot be deleted.';
        }
        $actorRank = self::userRank($actor);
        if ($actorRank === self::RANK_SUPER || self::roleRank($role->name) < $actorRank) {
            return null;
        }

        return $actorRank >= self::RANK_ADMIN
            ? 'Only a super admin can delete an admin role.'
            : 'You can only delete roles ranked below your own.';
    }

    /** $target must rank below $actor, and every site of $target must be one $actor manages. */
    private static function manageDenied(Model $actor, int $actorRank, Model $target): ?string
    {
        $targetRank = self::userRank($target);
        if ($targetRank >= $actorRank) {
            return $targetRank >= self::RANK_ADMIN
                ? 'Only a super admin can manage an admin.'
                : 'You can only manage people ranked below you.';
        }
        $managed = Site::getSupportedSitesForUser((int) $actor->id)->pluck('id')->map(fn ($id) => (int) $id)->all();
        $theirs = DB::table('site_user')->where('user_id', $target->getKey())->pluck('site_id')->map(fn ($id) => (int) $id)->all();
        if (array_diff($theirs, $managed)) {
            return 'This person also works on sites you do not manage.';
        }

        return null;
    }
}
