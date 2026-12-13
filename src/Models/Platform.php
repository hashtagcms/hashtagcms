<?php

namespace HashtagCms\Models;

/**
 * @property int $id
 * @property string $link_rewrite
 */
class Platform extends AdminBaseModel
{
    protected $guarded = [];

    /**
     * with site
     *
     * @return \Illuminate\Database\Eloquent\Relations\BelongsToMany
     */
    public function site()
    {
        return $this->belongsToMany(Site::class);
    }
}
