<?php

namespace HashtagCms\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Models\Permission;

class RolesrightController extends BaseAdminController
{
    protected $dataFields = ['id', 'name', 'label', 'updated_at'];

    protected $dataSource = Permission::class;

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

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
            'description' => 'nullable|max:1000|string',
        ];

        $validator = Validator::make($request->all(), $rules);

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        $data = $request->all();

        $saveData['name'] = $data['name'];
        $saveData['label'] = $data['label'];
        $saveData['description'] = $data['description'] ?? null;

        $arrSaveData = ['model' => $this->dataSource,  'data' => $saveData];

        if (($data['actionPerformed'] ?? '') == 'edit') {

            $where = $data['id'];
            //This is in base controller
            $savedData = $this->saveData($arrSaveData, $where);

        } else {
            //This is in base controller
            $savedData = $this->saveData($arrSaveData);
        }

        $viewData['id'] = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL'] = $data['backURL'] ?? null;
        $viewData['isSaved'] = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }
}
