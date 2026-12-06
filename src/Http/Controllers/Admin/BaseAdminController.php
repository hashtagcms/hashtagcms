<?php

namespace HashtagCms\Http\Controllers\Admin;

use Illuminate\Foundation\Auth\Access\AuthorizesRequests;
use Illuminate\Foundation\Bus\DispatchesJobs;
use Illuminate\Foundation\Validation\ValidatesRequests;
use Illuminate\Http\Request;
use Illuminate\Routing\Controller as BaseController;
use HashtagCms\Core\Traits\Admin\AdminCrud;
use HashtagCms\Core\Traits\Admin\BaseAdmin;
use HashtagCms\Core\Traits\Admin\LogManager;
use HashtagCms\Core\Traits\Admin\UploadManager;

class BaseAdminController extends BaseController
{
    use AdminCrud, AuthorizesRequests, BaseAdmin,
        DispatchesJobs, LogManager, UploadManager, ValidatesRequests;

    public function __construct(Request $request)
    {

    }

    /**
     * A 403 answer when the signed-in user does not manage every one of these sites, else null. For endpoints that
     * take a site id from the request instead of using the admin's current site.
     */
    protected function siteAccessDenied(mixed ...$siteIds): ?\Illuminate\Http\JsonResponse
    {
        foreach ($siteIds as $siteId) {
            if (!\HashtagCms\Core\Policies\AdminAccess::canManageSite($siteId)) {
                return response()->json(['error' => true, 'message' => 'You do not have access to this site.'], 403);
            }
        }

        return null;
    }

    /**
     * Get By Id
     *
     * @param  int  $id
     * @return array
     */
    protected function getById($id = 0)
    {

        $dataSource = $this->getDataSource();
        $dataWith = $this->getDataWith();

        $data['results'] = [];

        if ($id > 0) {
            $data['results'] = $dataSource::getById($id, $dataWith);
        }

        return $data;

    }
}
