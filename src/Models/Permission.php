<?php

namespace HashtagCms\Models;

/**
 * @property int $id
 * @property string $name
 */
class Permission extends AdminBaseModel
{
    protected $guarded = [];

    public function roles()
    {
        return $this->belongsToMany(Role::class);
    }
}
