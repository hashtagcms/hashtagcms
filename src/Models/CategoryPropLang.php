<?php

namespace HashtagCms\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use HashtagCms\Core\Scopes\LangScope;

/**
 * A category property's value and description in one language. Optional: without a row, or where a column is null,
 * the property's own value and description are used.
 *
 * @property int $category_prop_id
 * @property int $lang_id
 * @property string|null $value
 * @property string|null $description
 */
class CategoryPropLang extends AdminBaseModel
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
