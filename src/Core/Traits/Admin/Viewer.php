<?php

namespace HashtagCms\Core\Traits\Admin;

use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Gate;
use HashtagCms\Models\CmsModule;
use HashtagCms\Models\CmsPermission;
use HashtagCms\Core\Helpers\Message;
use Illuminate\Support\Facades\Log;
use HashtagCms\Core\Policies\AdminAccess;

trait Viewer
{
    /**
     * @param  bool  $checkPolicy
     * @return mixed
     */
    public function viewNow($viewName, $data, $checkPolicy = true)
    {

        if ($checkPolicy == true) {

            if (!$this->checkPolicy('read')) {

                return htcms_admin_view('common.error', Message::getReadError(['backUrl' => $this->getBackURL()]));

            }
        }

        return htcms_admin_view($viewName, $data);

    }

    /**
     * The user's admin flag and their grant on the module (see {@see AdminAccess::moduleInfo()}).
     *
     * @param  null  $module_name
     * @return array
     */
    public function getModuleInfo($module_name = null)
    {
        return AdminAccess::moduleInfo($module_name);
    }

    /**
     * Whether the signed-in user may perform `$rights` (read, edit, delete, publish, download, or any permission
     * in the `permissions` table) on this module, and on `$resource` when given. See {@see AdminAccess::allows()}.
     *
     * @param  string  $rights
     * @return bool
     */
    protected function checkPolicy($rights = '', $resource = null, $module = null)
    {
        return AdminAccess::allows((string) $rights, $resource, $module);
    }

    /**
     * Same as {@see checkPolicy()}: `if ($this->can('download', $record)) { ... }`.
     * Laravel's `$this->authorize('download', $record)` asks the same policy and answers a refusal with a 403.
     */
    protected function can(string $action, $resource = null, ?string $module = null): bool
    {
        return AdminAccess::allows($action, $resource, $module);
    }

    /**
     * check if it has readonly access for a module
     *
     * @return bool
     */
    private function isReadOnly($moduleInfo)
    {
        return ($moduleInfo == false) ? true : (($moduleInfo->readonly == 1) ? true : false);
    }
}
