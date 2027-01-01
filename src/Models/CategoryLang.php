<?php

namespace HashtagCms\Models;

use HashtagCms\Core\Scopes\LangScope;
use HashtagCms\Core\Scopes\SiteScope;

class CategoryLang extends AdminBaseModel
{
    protected $guarded = [];

    /** The table has no id column, and PostgreSQL would be asked to return it after an insert. */
    public $incrementing = false;

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new LangScope);
    }

    public function theme()
    {
        return $this->hasOneThrough(Theme::class, CategorySite::class, 'category_id', 'id', 'category_id', 'theme_id')
            ->withoutGlobalScope(SiteScope::class);
    }

    public function site()
    {
        return $this->hasOneThrough(Site::class, Category::class, 'id', 'id', 'category_id', 'site_id');
    }

    public function prefered()
    {
        return $this->belongsTo(Category::class, 'category_id', 'id');
    }
}
