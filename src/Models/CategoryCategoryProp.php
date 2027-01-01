<?php

namespace HashtagCms\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use HashtagCms\Core\Scopes\SiteScope;

/**
 * One category property given to one category, on one site and platform.
 *
 * @property int $id
 * @property int $category_id
 * @property int $category_prop_id
 * @property int $site_id
 * @property int $platform_id
 */
class CategoryCategoryProp extends AdminBaseModel
{
    use SoftDeletes;

    protected $guarded = [];

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new SiteScope);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<CategoryProp, $this>
     */
    public function property(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(CategoryProp::class, 'category_prop_id');
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Category, $this>
     */
    public function category(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Category::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\BelongsTo<Platform, $this>
     */
    public function platform(): \Illuminate\Database\Eloquent\Relations\BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }
}
