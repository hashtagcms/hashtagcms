<?php

namespace HashtagCms\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use HashtagCms\Core\Scopes\LangScope;

class ModulePropLang extends AdminBaseModel
{
    use SoftDeletes;

    protected $guarded = [];

    /** The table has no id column, and PostgreSQL would be asked to return it after an insert. */
    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new LangScope);
    }
}
