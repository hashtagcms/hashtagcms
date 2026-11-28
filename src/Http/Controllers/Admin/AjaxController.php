<?php

namespace HashtagCms\Http\Controllers\Admin;

use HashtagCms\Models\Site;

class AjaxController extends BaseAdminController
{
    /**
     * Set Language in session
     *
     * @param  int  $lang_id
     * @return \Illuminate\Session\SessionManager|\Illuminate\Session\Store|mixed
     */
    public function setLanguage($lang_id = 1)
    {

        return htcms_set_language_id_for_admin((int) $lang_id);
    }

    public function setSiteId($site_id = 1)
    {
        $siteId = (int) $site_id;
        $user = auth()->user();

        if ($user) {
            $supportedSites = Site::getSupportedSitesForUser($user->id);
            if ($supportedSites->find($siteId) === null) {
                return response()->json(['error' => true, 'message' => 'You do not have access to this site.'], 403);
            }
        }

        return htcms_set_siteId_for_admin($siteId);
    }

    public function getInfo($model = '', $id = 0)
    {

        if ($this->checkPolicy('read', null, $model)) {
            $namespace = config('hashtagcms.namespace');
            $controllerClass = $namespace . "Http\Controllers\Admin\\" . ucfirst($model) . 'Controller';

            if (!class_exists($controllerClass)) {
                return response()->json(['error' => true, 'message' => 'Controller not found.'], 404);
            }

            return app($controllerClass)->getById($id);
        }

        return response()->json(['error' => true, 'message' => "Sorry! You don't have permission to read"], 403);

    }
}
