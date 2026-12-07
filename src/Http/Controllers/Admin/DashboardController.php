<?php

namespace HashtagCms\Http\Controllers\Admin;

use HashtagCms\Models\Category;
use HashtagCms\Models\Comment;
use HashtagCms\Models\Contact;
use HashtagCms\Models\Subscriber;
use HashtagCms\Core\Helpers\Message;

class DashboardController extends BaseAdminController
{
    public function index($more = null)
    {
        if (! $this->checkPolicy('read')) {
            return htcms_admin_view('common.error', Message::getReadError());
        }
        $topPageLimit = htcms_admin_config('chartPages', true);

        $graphData['categories'] = Category::getReadCounts($topPageLimit);
        $graphData['pages'] = Category::getContentReadCounts($topPageLimit);

        // Show a tile only to users who can open that module: the counts are data, and the links would 403.
        $siteId = htcms_get_siteId_for_admin();
        $tiles = [
            ['module' => 'contact', 'model' => Contact::class, 'label' => 'Contacts', 'icon' => 'fa fa-telegram'],
            ['module' => 'subscriber', 'model' => Subscriber::class, 'label' => 'Subscribers', 'icon' => 'fa fa-handshake-o'],
            ['module' => 'comment', 'model' => Comment::class, 'label' => 'Comments', 'icon' => 'fa fa-comments-o'],
        ];
        $dashboardData = [];
        foreach ($tiles as $tile) {
            if (! $this->checkPolicy('read', null, $tile['module'])) {
                continue;
            }
            $todayCount = $tile['model']::today()->where('site_id', $siteId)->count();
            $dashboardData[] = [
                'label' => $tile['label'].(($todayCount > 0) ? " ( $todayCount <span class='new'>new</span> )" : ''),
                'total' => $tile['model']::where('site_id', $siteId)->count(),
                'icon' => $tile['icon'],
                'link' => $tile['module'],
            ];
        }
        $data['data'] = $dashboardData;
        $data['graphData'] = json_encode($graphData);

        return htcms_admin_view('dashboard.index', $data);
    }
}
