<?php

namespace HashtagCms\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use HashtagCms\Core\Scopes\SiteScope;

class SiteProp extends AdminBaseModel
{
    use SoftDeletes;

    protected $guarded = [];

    /**
     * @override
     * boot
     */
    protected static function boot()
    {

        parent::boot();
        static::addGlobalScope(new SiteScope);

        // System properties the CMS itself depends on cannot be deleted from the admin.
        static::deleting(function (SiteProp $prop) {
            return ! $prop->isSystem();
        });
    }

    /** Names of the properties the CMS manages itself (deleting site_installed would reopen the installer). */
    public const SYSTEM_PROPS = ['site_installed'];

    public function isSystem(): bool
    {
        return in_array((string) $this->name, self::SYSTEM_PROPS, true);
    }

    /**
     * Get Site Group
     *
     * @return array
     */
    public static function getSiteGroup()
    {
        $siteGroup = SiteProp::all('group_name')->where('group_name', '!=', '')->groupBy('group_name')->toArray();
        $all = [];
        foreach ($siteGroup as $key => $menu) {
            $all[] = $key;
        }

        return $all;
    }

    /**
     * with site
     *
     * @return mixed
     */
    public function site()
    {
        return $this->belongsTo(Site::class);
    }

    /**
     * with platform
     *
     * @return mixed
     */
    public function platform()
    {
        return $this->belongsTo(Platform::class);
    }


    /**
     * Get Site Prop Group
     *
     * @param $siteId
     * @param $term
     * @return \Illuminate\Support\Collection 
     */
    public static function searchSitePropGroup($siteId, $term)
    {
       $groups = SiteProp::where('group_name', 'like', "%{$term}%")
            ->whereNotNull('group_name')
            ->where('group_name', '!=', '')
            ->where('site_id', $siteId)
            ->distinct()
            ->orderBy('group_name')            
            ->pluck('group_name');            

        return $groups;
        

    }
}
