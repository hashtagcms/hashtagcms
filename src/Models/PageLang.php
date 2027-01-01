<?php

namespace HashtagCms\Models;

use HashtagCms\Core\Scopes\LangScope;

class PageLang extends AdminBaseModel
{
    protected $guarded = [];

    /** The table has no id column, and PostgreSQL would be asked to return it after an insert. */
    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new LangScope);
    }

    public function page()
    {
        return $this->belongsTo(Page::class);
    }
}
