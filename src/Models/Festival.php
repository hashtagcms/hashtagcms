<?php

namespace HashtagCms\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use HashtagCms\Core\Scopes\SiteScope;

/**
 * @property int $id
 * @property int $site_id
 */
class Festival extends AdminBaseModel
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

        // The site config (and so the frontend) carries the festivals showing today: any add, edit,
        // publish toggle or delete must drop the cached config, or the old festival keeps showing.
        $clearSiteConfig = static fn (Festival $festival) => Site::clearConfigCache($festival->site_id);
        static::saved($clearSiteConfig);
        static::deleted($clearSiteConfig);
    }

    /**
     * Get modules
     *
     * @param  null  $user_id
     * @return \Illuminate\Database\Eloquent\Builder[]|\Illuminate\Database\Eloquent\Collection
     */
    public static function getAllFestivals($user_id = null)
    {
        return static::where('publish_status', 1)->orderBy('position', 'asc')->get();
    }
}
