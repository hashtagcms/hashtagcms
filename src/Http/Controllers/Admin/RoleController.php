<?php

namespace HashtagCms\Http\Controllers\Admin;

use HashtagCms\Core\Policies\StaffRules;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Models\Permission;
use HashtagCms\Models\Role;

class RoleController extends BaseAdminController
{
    protected $dataFields = ['id', 'name', 'label', 'updated_at'];

    protected $dataSource = Role::class;

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $bindDataWithAddEdit = ['allPermissions' => ['dataSource' => Permission::class, 'method' => 'all']];

    /**
     * @return \Illuminate\Http\RedirectResponse|mixed
     */
    public function store(Request $request)
    {

        if (! $this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }

        $rules = [
            'name' => 'required|max:255|string',
            'label' => 'nullable|max:255|string',
            'description' => 'nullable|string',
        ];

        $validator = Validator::make($request->all(), $rules);

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        $data = $request->all();

        $existing = (($data['actionPerformed'] ?? '') == 'edit') ? Role::find((int) ($data['id'] ?? 0)) : null;
        if ($denied = $this->roleSaveDenied($existing, (string) $data['name'])) {
            return htcms_admin_view('common.error', ['message' => $denied]);
        }

        $saveData['name'] = $data['name'];
        $saveData['label'] = $data['label'] ?? null;
        $saveData['description'] = $data['description'] ?? null;

        $permissions = $data['permissions'] ?? [];       
        $updatePermission = $data['updatePermission'] ?? false;

        $arrSaveData = ['model' => $this->dataSource,  'data' => $saveData];

        if (($data['actionPerformed'] ?? '') == 'edit') {

            $where = $data['id'];
            //This is in base controller
            $savedData = $this->saveData($arrSaveData, $where);

            $id = $savedData['id'];

        } else {
            //This is in base controller
            $savedData = $this->saveData($arrSaveData);
            $id = $savedData['id'];
            $updatePermission = true;
        }

        //Insert/Update Permission
        if (! empty($permissions) && $updatePermission == true) {
            $role = Role::find($id);
            $role->detachAllPermissions(); //remove old roles

            //Get Roles
            $allPermissions = Permission::find($permissions);
            $role->giveAllPermissionTo($allPermissions); //Assign new roles

        }

        $viewData['id'] = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL'] = $data['backURL'] ?? null;
        $viewData['isSaved'] = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }

    /** Why the signed-in user may not save this role, or null when allowed: see {@see StaffRules}. */
    protected function roleSaveDenied(?Role $existing, string $newName): ?string
    {
        $me = auth()->user();

        return $me === null ? 'Unauthenticated.' : StaffRules::roleSaveDenied($me, $existing, $newName);
    }

    /** Delete a role, if {@see StaffRules} lets the signed-in user. */
    public function destroy($id)
    {
        $role = Role::find($id);
        $me = auth()->user();
        if ($role !== null && $me !== null && ($denied = StaffRules::roleDeleteDenied($me, $role)) !== null) {
            return json_encode(['id' => $id, 'success' => 0, 'message' => ['status' => 403, 'title' => 'Not deleted', 'message' => $denied]]);
        }

        return parent::destroy($id);
    }
}
