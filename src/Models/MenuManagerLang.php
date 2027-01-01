<?php

namespace HashtagCms\Models;

use HashtagCms\Core\Scopes\LangScope;

/**
 * The name of a menu item in one language.
 *
 * @property int $menu_manager_id
 * @property int $lang_id
 * @property string $name
 */
class MenuManagerLang extends AdminBaseModel
{
    protected $guarded = [];

    /** The table has no id column, and PostgreSQL would be asked to return it after an insert. */
    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new LangScope);
    }
}
