<?php

namespace HashtagCms\Models;

use Illuminate\Database\Eloquent\SoftDeletes;
use HashtagCms\Core\Scopes\LangScope;
use HashtagCms\Core\Scopes\SiteScope;

/**
 * A category property: a name that code reads, with a value. All sites share the properties;
 * `category_category_props` says which categories of a site have one, per platform.
 * CategoryPropLang can give the value and description of a language.
 *
 * @property int $id
 * @property string $name
 * @property string $description
 * @property string $value
 * @property-read CategoryPropLang|null $lang
 */
class CategoryProp extends AdminBaseModel
{
    use SoftDeletes;

    protected $guarded = [];

    protected static function boot()
    {
        parent::boot();
        // A deleted property is not listed as mapped to categories. The admin only deletes one that no other site uses.
        static::deleted(fn (CategoryProp $prop) => $prop->assignments()->withoutGlobalScope(SiteScope::class)->delete());
    }

    /**
     * The translation to the current language, if there is one
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasOne<CategoryPropLang, $this>
     */
    public function lang(): \Illuminate\Database\Eloquent\Relations\HasOne
    {
        return $this->hasOne(CategoryPropLang::class);
    }

    /**
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<CategoryPropLang, $this>
     */
    public function langs(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CategoryPropLang::class)->withoutGlobalScope(LangScope::class);
    }

    /**
     * The categories and platforms of the current site that have the property
     *
     * @return \Illuminate\Database\Eloquent\Relations\HasMany<CategoryCategoryProp, $this>
     */
    public function assignments(): \Illuminate\Database\Eloquent\Relations\HasMany
    {
        return $this->hasMany(CategoryCategoryProp::class);
    }

    /**
     * Save the text of one language. Without a value and a description, the language uses the property's own again.
     */
    public function translate(int $langId, ?string $value, ?string $description = null): void
    {
        $text = ['value' => $value, 'description' => $description];
        $row = $this->langs()->where('lang_id', $langId);

        if ($value === null && $description === null) {
            $row->forceDelete();
        } elseif ((clone $row)->exists()) {
            $row->update($text);
        } else {
            $this->langs()->create($text + ['lang_id' => $langId]);
        }
    }

    /**
     * A category's properties on one platform, as name => value: the current language's value if it has one, or else
     * the property's own.
     *
     * @return array<string, string>
     */
    public static function valuesFor(int $categoryId, int $siteId, int $platformId): array
    {
        $props = static::with('lang')
            ->whereHas('assignments', fn ($query) => $query->withoutGlobalScope(SiteScope::class)->where([
                ['category_id', '=', $categoryId],
                ['site_id', '=', $siteId],
                ['platform_id', '=', $platformId],
            ]))
            ->orderBy('id')
            ->get();

        $values = [];
        foreach ($props as $prop) {
            $values[$prop->name] = $prop->lang->value ?? $prop->value;
        }

        return $values;
    }

    /**
     * The properties of these categories of a site on one platform, each once, and which category has which. Texts are
     * the current language's, or else the property's own. At most three queries, whatever the number of either.
     *
     * @param  array<int>  $categoryIds
     * @return array{props: array<int, array{id: int, name: string, value: string, description: string}>, mapping: array<int, array{categoryId: int, propIds: array<int>}>}
     */
    public static function forCategories(array $categoryIds, int $siteId, int $platformId): array
    {
        $propIds = [];
        $rows = CategoryCategoryProp::withoutGlobalScope(SiteScope::class)
            ->where('site_id', $siteId)->where('platform_id', $platformId)
            ->orderBy('category_id')->orderBy('category_prop_id')
            ->toBase()->get(['category_id', 'category_prop_id']);
        $wanted = array_flip($categoryIds);
        foreach ($rows as $row) {
            if (isset($wanted[$row->category_id])) {
                $propIds[(int) $row->category_id][(int) $row->category_prop_id] = (int) $row->category_prop_id;
            }
        }
        if ($propIds === []) {
            return ['props' => [], 'mapping' => []];
        }

        $props = [];
        foreach (static::with('lang')->whereIn('id', array_unique(array_merge(...array_values($propIds))))->orderBy('id')->get() as $prop) {
            $props[$prop->id] = [
                'id' => (int) $prop->id,
                'name' => $prop->name,
                'value' => $prop->lang->value ?? $prop->value,
                'description' => $prop->lang->description ?? $prop->description,
            ];
        }

        $mapping = [];
        foreach ($propIds as $categoryId => $ids) {
            $ids = array_values(array_intersect_key($ids, $props)); // without deleted properties
            if ($ids !== []) {
                $mapping[] = ['categoryId' => $categoryId, 'propIds' => $ids];
            }
        }

        return ['props' => array_values($props), 'mapping' => $mapping];
    }

    /**
     * What selecting these categories and platforms changes on a site. A newly selected category or platform gets the
     * property with all the others. A pair of a category and a platform that were both selected before stays as it is,
     * with the property or without: a site may have given it to one category on web and to another on mobile only.
     *
     * @param  array<int|string>  $categoryIds
     * @param  array<int|string>  $platformIds
     * @return array{add: array<int, array{category_id: int, platform_id: int}>, remove: array<int>}
     */
    public function assignmentChanges(int $siteId, array $categoryIds, array $platformIds): array
    {
        $categoryIds = array_unique(array_map('intval', $categoryIds));
        $platformIds = array_unique(array_map('intval', $platformIds));

        $current = $this->assignments()->withoutGlobalScope(SiteScope::class)->where('site_id', $siteId)->get();
        $hadCategories = $current->pluck('category_id')->map('intval')->all();
        $hadPlatforms = $current->pluck('platform_id')->map('intval')->all();

        $add = [];
        foreach ($categoryIds as $categoryId) {
            foreach ($platformIds as $platformId) {
                if (! in_array($categoryId, $hadCategories, true) || ! in_array($platformId, $hadPlatforms, true)) {
                    $add[] = ['category_id' => $categoryId, 'platform_id' => $platformId];
                }
            }
        }

        $remove = $current
            ->filter(fn ($row) => ! in_array((int) $row->category_id, $categoryIds, true) || ! in_array((int) $row->platform_id, $platformIds, true))
            ->pluck('id')->all();

        return ['add' => $add, 'remove' => $remove];
    }

    /**
     * Give the property to these categories of a site on these platforms, and take it from the site's others.
     * Other sites keep theirs. See assignmentChanges().
     *
     * @param  array<int|string>  $categoryIds
     * @param  array<int|string>  $platformIds
     */
    public function assignTo(int $siteId, array $categoryIds, array $platformIds): void
    {
        $changes = $this->assignmentChanges($siteId, $categoryIds, $platformIds);

        CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->whereIn('id', $changes['remove'])->delete();
        foreach ($changes['add'] as $row) {
            $this->assignments()->create($row + ['site_id' => $siteId]);
        }
    }

    /**
     * Names of the other sites where a category has this property
     *
     * @return array<int, string>
     */
    public function otherSites(int $siteId): array
    {
        return Site::whereIn('id', CategoryCategoryProp::withoutGlobalScope(SiteScope::class)
            ->where('category_prop_id', $this->id)->where('site_id', '!=', $siteId)->select('site_id'))
            ->orderBy('id')->pluck('name')->all();
    }

    /**
     * The admin's current language, for the form's translation fields; null if the current site has only one language
     */
    public static function translationLanguage(): ?string
    {
        $languages = Site::find((int) htcms_get_siteId_for_admin())?->language()->pluck('langs.name', 'langs.id') ?? collect();

        return $languages->count() > 1 ? $languages->get(htcms_get_language_id_for_admin()) : null;
    }
}
