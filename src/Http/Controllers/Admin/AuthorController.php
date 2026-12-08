<?php

namespace HashtagCms\Http\Controllers\Admin;

use HashtagCms\Core\Attributes\ChangesData;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Validator;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Core\Policies\StaffRules;
use Illuminate\Support\Facades\DB;
use HashtagCms\Models\CmsModule;
use HashtagCms\Models\CmsPermission;
use HashtagCms\Models\Role;
use HashtagCms\Models\Site;
use HashtagCms\Models\User;

class AuthorController extends BaseAdminController
{
    protected $dataFields = [
        'id',
        'name',
        'user_type',
        ['label' => 'Roles', 'key' => 'roles.name', 'showAllScopes' => true],
        'email',
        'updated_at'
    ];

    protected $dataSource = User::class;

    protected $dataWith = 'roles';


    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $minResults = 1;

    protected $moreActionFields = [
        [
            'label' => 'Permission',
            'icon_css' => 'fa fa-lock',
            'action' => 'permission',
            'action_append_field' => 'id'
        ],
    ];

    protected $bindDataWithAddEdit = [
        'allRoles' => ['dataSource' => Role::class, 'method' => 'all'],
        'allSites' => ['dataSource' => Site::class, 'method' => 'all'],
        'userTypes' => ['dataSource' => User::class, 'method' => 'getUserTypes'],
    ];

    /**
     * Inject a role → permissions + access-level map so the view can show
     * what each role allows (and whether sites are auto-assigned) without AJAX.
     */
    protected function getExtraDataForEdit($bindData = null, $useBoth = false)
    {
        $data = parent::getExtraDataForEdit($bindData, $useBoth);

        // Super-admin role slugs — must match RoleManager::isSuperAdmin()
        $superAdminSlugs = ['super-admin', 'super-duper-admin'];

        // Eager-load permissions for every role in a single query
        $rolesWithPermissions = Role::with('permissions')->get();

        $rolePermissionsMap = [];
        foreach ($rolesWithPermissions as $role) {
            $isSuperAdmin = in_array(strtolower($role->name), $superAdminSlugs);

            $rolePermissionsMap[$role->id] = [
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
                'permissions' => $role->permissions->map(fn($p) => [
                    'id' => $p->id,
                    'name' => $p->name,
                ])->values()->toArray(),
            ];
        }

        $data['rolePermissionsMap'] = json_encode($rolePermissionsMap);

        return $data;
    }

    /**
     * Store a newly created resource in storage.
     *
     * @return \Illuminate\Http\Response
     */
    public function store(Request $request)
    {

        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }

        $rules = [
            'email' => ['required', 'email', 'max:255', Rule::unique('users')->whereNull('deleted_at')->ignore($request->input('id', 0))],
            'name' => 'required|max:255|string',
            // A new author needs a password; on edit an empty password leaves the current one unchanged.
            'password' => (($request->input('actionPerformed') === 'edit' || (int) $request->input('id', 0) > 0) ? 'nullable' : 'required') . '|max:255|string',
            'facebook_user_id' => 'nullable|max:255|string',
            'google_user_id' => 'nullable|max:255|string',
            'remember_token' => 'nullable|max:100|string',
        ];

        $validator = Validator::make($request->all(), $rules);

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();
        $data = request()->all();

        $saveData['name'] = $data['name'];
        $saveData['email'] = $data['email'];
        $saveData['user_type'] = $data['user_type'] ?? 'Staff';

        $roles = $data['roles'] ?? [];
        $updateRoles = ($data['updateRoles'] ?? 0) == 1;

        $sites = $data['sites'] ?? [];
        $updateSites = ($data['updateSites'] ?? 0) == 1;

        $targetId = (($data['actionPerformed'] ?? '') == 'edit') ? (int) ($data['id'] ?? 0) : null;
        $denied = $this->roleChangeDenied($targetId, $updateRoles ? (array) $roles : null, $updateSites ? (array) $sites : null, $saveData['user_type']);
        if ($denied !== null) {
            return htcms_admin_view('common.error', ['message' => $denied]);
        }

        if (!empty($data['password'])) {
            $saveData['password'] = User::makePassword($data['password']);
        }

        //date
        $saveData['updated_at'] = htcms_get_current_date();
        if (($data['actionPerformed'] ?? '') !== 'edit') {
            $saveData['created_at'] = htcms_get_current_date();
        }

        $arrSaveData = ['model' => $this->dataSource, 'data' => $saveData];

        if (($data['actionPerformed'] ?? '') == 'edit') {

            $where = $data['id'];
            //This is in base controller
            $savedData = $this->saveData($arrSaveData, $where);

            $id = $savedData['id'];

        } else {
            //This is in base controller
            $savedData = $this->saveData($arrSaveData);

            $id = $savedData['id'];
        }

        $user = User::find($id);

        if ($saveData['user_type'] === 'Staff') {
            //Insert/Update Roles
            if (!empty($roles) && $updateRoles == true) {
                // roleChangeDenied() above already refused admin roles to anyone but a super admin.
                $user->detachAllRoles(); //remove old roles

                //Get Roles
                $allRoles = Role::find($roles);
                $user->assignMultipleRole($allRoles); //Assign new roles
            }

            //Insert/Update Site relation
            if (!empty($sites) && $updateSites == true) {
                $user->detachAllSites(); //remove old sites

                //Get Sites
                $allSites = Site::find($sites);
                $user->assignMultipleSite($allSites); //Assign new sites

            }
        }

        $viewData['id'] = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL'] = $data['backURL'] ?? null;
        $viewData['isSaved'] = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }

    /**
     * Save Permission
     *
     * @param  $id
     * @return mixed
     */
    public function permission($user_id = 0)
    {

        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(), \request()->ajax());
        }

        if ($user_id == 0) {
            return ['error' => "Unable to read data for userId: $user_id"];
        }

        $allModules = CmsModule::getAdminModules();

        $userWithModules = User::with('cmsmodules')->find($user_id);

        $viewData['results'] = ['id' => $user_id];
        $viewData['allModules'] = $allModules;
        $viewData['isSuperAdmin'] = $userWithModules->isSuperAdmin() || $userWithModules->isAdmin();
        $viewData['userModules'] = $userWithModules;
        $viewData['backURL'] = $this->getBackURL();
        $viewData['actionPerformed'] = 'edit';

        return htcms_admin_view('author.permission', $viewData);

    }

    /**
     * Save Module Permission
     *
     * @return mixed
     */
    #[ChangesData]
    public function saveModulePermissions()
    {

        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }
        try {
            $data = request()->all();

            $cmsModuleData = $data['cmsModuleData'];

            $userId = (int) ($data['userId'] ?? 0);

            // Nobody changes their own grants; anyone but a super admin only those of people ranked below them.
            $target = User::find($userId);
            $denied = $target === null ? 'User not found.' : StaffRules::modulePermissionsDenied(auth()->user(), $target);
            if ($denied !== null) {
                return response()->json(['isSaved' => false, 'status' => 403, 'message' => $denied], 403);
            }

            $saveData = array();

            $savedData = array();

            foreach ($cmsModuleData as $cmsModule) {

                $isReadOnly = (isset($cmsModule['readonly']) && $cmsModule['readonly'] === true) ? 1 : 0;
                $selected = $cmsModule['selected'] ?? 0;

                if ($selected) {
                    $saveData[] = array('module_id' => $cmsModule['id'], 'user_id' => $userId, 'readonly' => $isReadOnly);
                }

                if (!empty($cmsModule['child'])) {

                    foreach ($cmsModule['child'] as $child) {

                        $isReadOnly = (isset($child['readonly']) && $child['readonly'] === true) ? 1 : 0;
                        $selected = $child['selected'] ?? 0;

                        if ($selected) {
                            $saveData[] = array('module_id' => $child['id'], 'user_id' => $userId, 'readonly' => $isReadOnly);
                        }
                    }

                }
            }

            //Delete old
            CmsPermission::detachOldModules($userId);

            $this->rawInsert('cms_permissions', $saveData);
            $savedData = ['isSaved' => true];

        } catch (\Exception $exception) {
            $savedData = array('message' => $exception->getMessage());
        }

        return $savedData;

    }

    /** Role names that make a user an admin (RoleManager::isAdmin). Only a super admin may grant them. */
    public const PRIVILEGED_ROLES = ['super-admin', 'super-duper-admin', 'admin'];

    /**
     * Why the signed-in user may not save this person, or null when it is allowed: see {@see StaffRules}. Null
     * $roles / $sites means "not being changed"; the current roles or sites posted again count as no change.
     */
    protected function roleChangeDenied(?int $targetUserId, ?array $roles, ?array $sites, ?string $userType = null): ?string
    {
        $me = auth()->user();
        if ($me === null) {
            return 'Unauthenticated.';
        }
        $target = ($targetUserId !== null && $targetUserId > 0) ? User::find($targetUserId) : null;
        if ($target !== null) {
            if ($roles !== null && self::sameIds($roles, $target->roles()->pluck('roles.id')->all())) {
                $roles = null;
            }
            if ($sites !== null && self::sameIds($sites, DB::table('site_user')->where('user_id', $target->id)->pluck('site_id')->all())) {
                $sites = null;
            }
        }

        return StaffRules::userSaveDenied($me, $target, $roles, $sites, $userType);
    }

    private static function sameIds(array $a, array $b): bool
    {
        $a = array_values(array_unique(array_map('intval', $a)));
        $b = array_values(array_unique(array_map('intval', $b)));
        sort($a);
        sort($b);

        return $a === $b;
    }

    /** Delete an author, if {@see StaffRules} lets the signed-in user. */
    public function destroy($id)
    {
        $target = User::find($id);
        $me = auth()->user();
        if ($target !== null && $me !== null && ($denied = StaffRules::userDeleteDenied($me, $target)) !== null) {
            return json_encode(['id' => $id, 'success' => 0, 'message' => ['status' => 403, 'title' => 'Not deleted', 'message' => $denied]]);
        }

        return parent::destroy($id);
    }
}
