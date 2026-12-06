<?php

namespace App\Http\Controllers\Admin;

use HashtagCms\Core\Attributes\AdminAction;
use HashtagCms\Http\Controllers\Admin\BaseAdminController;

/** An app's own admin module with a custom `export` permission, for AdminRbacCustomActionTest. */
class ReportdemoController extends BaseAdminController
{
    public function index($more = null)
    {
        return response($this->can('export') ? 'can export' : 'cannot export');
    }

    #[AdminAction('export')]
    public function export()
    {
        return response('exported');
    }

    public function authorized()
    {
        $this->authorize('export');

        return response('authorized');
    }
}
