<?php

namespace HashtagCms\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use HashtagCms\Core\Traits\Admin\Common;

/**
 * @property int $id
 * @property string $name
 * @property string|null $description
 */
class Role extends AdminBaseModel
{
    use Common;

    protected $guarded = [];

    /**
     * Get Permission
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany<Permission, $this>
     */
    public function permissions()
    {
        return $this->belongsToMany(Permission::class);
    }

    /**
     * Give Permission
     *
     * @return Model
     */
    public function givePermissionTo(Permission $permission)
    {

        return $this->permissions()->save($permission);

    }

    /**
     * Assign All permissions
     *
     * @param  array  $allPermissions
     * @return array
     */
    public function giveAllPermissionTo($allPermissions = [])
    {
        $saved = [];
        foreach ($allPermissions as $permission) {
            $saved[] = $this->givePermissionTo($permission);
        }

        return $saved;
    }

    /**
     * Delete old permission
     *
     * @param  $permission
     * @return mixed
     */
    public function detachAllPermissions()
    {
        return DB::table('permission_role')->where('role_id', $this->id)->delete();
    }

    /**
     * @override
     * Find By Id
     *
     * @param  int  $id
     * @param  string  $with
     * @return array
     */
    public static function getById($id = 0, $with = '')
    {

        $data = parent::getById($id, 'permissions');
        $data['permissions'] = self::pivotToArray($data['permissions'], 'permission_id');

        return $data;
    }

    /**
     * What each role allows, by role id, as JSON for the staff form: its permissions, and whether it has every site
     * automatically.
     */
    public static function permissionsMap(): string
    {
        // Must match RoleManager::isSuperAdmin()
        $superAdminSlugs = ['super-admin', 'super-duper-admin'];

        $map = [];
        foreach (static::with('permissions')->get() as $role) {
            $isSuperAdmin = in_array(strtolower($role->name), $superAdminSlugs);

            $map[$role->id] = [
                'name' => $role->name,
                'description' => $role->description ?? '',
                'is_super_admin' => $isSuperAdmin,
                // site_access tells the view what to display for the Sites field
                'site_access' => $isSuperAdmin
                    ? 'all'        // super-admin: all sites automatically
                    : 'manual',    // admin/others: must be assigned specific sites
                'site_access_label' => $isSuperAdmin
                    ? 'All sites (automatic — no site assignment needed)'
                    : 'Specific sites only — must be manually assigned below',
                'permissions' => $role->permissions->toBase()->map(fn ($permission) => [
                    'id' => $permission->id,
                    'name' => $permission->name,
                ])->values()->toArray(),
            ];
        }

        return json_encode($map);
    }
}
