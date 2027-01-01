<?php

namespace HashtagCms\Models;

use HashtagCms\Core\Main\MenuLoader;
use HashtagCms\Core\Scopes\LangScope;
use HashtagCms\Core\Scopes\SiteScope;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;
use Illuminate\Database\Eloquent\SoftDeletes;

/**
 * An item of a website menu. `menu_group` names the menu (header, footer...). An item without a parent is at the top
 * level; an item with one is a link inside it. The name is kept per language in `menu_manager_langs`.
 *
 * @property int $id
 * @property int $site_id
 * @property string $menu_group
 * @property int|null $parent_id
 * @property string|null $link_rewrite
 * @property int|null $position
 * @property int|null $publish_status
 * @property string|null $menu_type link or module
 * @property string|null $module_alias
 * @property string|null $module_tag
 * @property string|null $page
 * @property string|null $menu_category
 * @property string|null $mobile_action
 * @property string|null $icons_css
 * @property string|null $icon
 * @property string|null $link_tag_image
 * @property string|null $target_version
 * @property int|null $login_required
 * @property int|null $platform_id null = every platform
 * @property-read MenuManagerLang|null $lang
 * @property-read \Illuminate\Database\Eloquent\Collection<int, MenuManagerLang> $langs
 */
class MenuManager extends AdminBaseModel
{
    use SoftDeletes;

    protected $guarded = [];

    protected static function boot()
    {
        parent::boot();
        static::addGlobalScope(new SiteScope);

        // The menus API shows a change at once.
        $clearMenus = static fn (self $item) => MenuLoader::clearCache($item->site_id);
        static::saved($clearMenus);
        static::deleted($clearMenus);
        static::restored($clearMenus);
    }

    /**
     * The name in the current language
     *
     * @return HasOne<MenuManagerLang, $this>
     */
    public function lang(): HasOne
    {
        return $this->hasOne(MenuManagerLang::class);
    }

    /**
     * The names in every language
     *
     * @return HasMany<MenuManagerLang, $this>
     */
    public function langs(): HasMany
    {
        return $this->hasMany(MenuManagerLang::class)->withoutGlobalScope(LangScope::class)->orderBy('lang_id');
    }

    /**
     * The name of the item this one is inside, in the current language (the admin's list shows and searches it)
     *
     * @return HasOne<MenuManagerLang, $this>
     */
    public function section(): HasOne
    {
        return $this->hasOne(MenuManagerLang::class, 'menu_manager_id', 'parent_id');
    }

    /**
     * @return HasMany<self, $this>
     */
    public function children(): HasMany
    {
        return $this->hasMany(self::class, 'parent_id');
    }

    /**
     * The platform the item is for; none = every platform
     *
     * @return BelongsTo<Platform, $this>
     */
    public function platform(): BelongsTo
    {
        return $this->belongsTo(Platform::class);
    }

    /** The name in a language, or else in the fallback language, or else in any. */
    public function nameIn(int $langId, ?int $fallbackLangId = null): string
    {
        $row = $this->langs->firstWhere('lang_id', $langId)
            ?? $this->langs->firstWhere('lang_id', $fallbackLangId)
            ?? $this->langs->first();

        return $row->name ?? '';
    }

    /** Save the name in one language; the other languages keep theirs. */
    public function translate(int $langId, string $name): void
    {
        $row = $this->langs()->where('lang_id', $langId);
        if ((clone $row)->exists()) {
            $row->update(['name' => $name]);
        } else {
            $this->langs()->create(['lang_id' => $langId, 'name' => $name]);
        }
        $this->unsetRelation('lang')->unsetRelation('langs');
    }

    /**
     * The menu categories in use on the current site
     *
     * @return array<int, string>
     */
    public static function menuCategories(): array
    {
        return static::query()->whereNotNull('menu_category')->distinct()->orderBy('menu_category')->pluck('menu_category')->all();
    }

    /**
     * The names of the current site's menus
     *
     * @return array<int, string>
     */
    public static function groups(): array
    {
        return static::query()->distinct()->orderBy('menu_group')->pluck('menu_group')->all();
    }

    /**
     * The menus to choose from in the form: header and footer, then the site's own
     *
     * @return array<int, string>
     */
    public static function groupsToChoose(): array
    {
        return array_values(array_unique(array_merge(['header', 'footer'], static::groups())));
    }

    /**
     * The current site's top-level items, which another item can be inside, named "menu: item" for the form
     *
     * @return array<int, array{id: int, name: string}>
     */
    public static function sections(): array
    {
        $langId = (int) htcms_get_language_id_for_admin();

        return static::with('langs')->whereNull('parent_id')
            ->orderBy('menu_group')->orderBy('position')->orderBy('id')->get()
            ->map(fn (self $item) => ['id' => $item->id, 'name' => $item->menu_group.': '.$item->nameIn($langId)])->all();
    }

    /**
     * A menu as a tree: its top-level items in order, each with the items inside it.
     *
     * @param  int|null  $platformId  only the items for this platform; null = all
     * @return array<int, array<string, mixed>>
     */
    public static function tree(string $group, int $siteId, int $langId, ?int $fallbackLangId = null, bool $publishedOnly = true, ?int $platformId = null): array
    {
        return static::trees($siteId, $langId, $fallbackLangId, $publishedOnly, $platformId, $group)[$group] ?? [];
    }

    /**
     * Every menu of a site (or only $group) by name, each as in tree()
     *
     * @return array<array-key, array<int, array<string, mixed>>>
     */
    public static function trees(int $siteId, int $langId, ?int $fallbackLangId = null, bool $publishedOnly = true, ?int $platformId = null, ?string $group = null): array
    {
        $rows = static::withoutGlobalScope(SiteScope::class)->with('langs')->where('site_id', $siteId)
            ->when($group !== null, fn ($query) => $query->where('menu_group', $group))
            ->when($publishedOnly, fn ($query) => $query->where('publish_status', 1))
            ->when($platformId !== null, fn ($query) => $query->where(
                fn ($query) => $query->whereNull('platform_id')->orWhere('platform_id', $platformId)
            ))
            ->orderBy('position')->orderBy('id')->get();
        $item = fn (self $row) => [
            'id' => $row->id,
            'name' => $row->nameIn($langId, $fallbackLangId),
            'link' => (string) $row->link_rewrite,
            'type' => $row->menu_type ?? 'link',
            'moduleAlias' => (string) $row->module_alias,
            'moduleTag' => (string) $row->module_tag,
            'page' => (string) $row->page,
            'category' => (string) $row->menu_category,
            'mobileAction' => (string) $row->mobile_action,
            'iconCss' => (string) $row->icons_css,
            'icon' => (string) $row->icon,
            'linkTagImage' => (string) $row->link_tag_image,
            'targetVersion' => (string) $row->target_version,
            'loginRequired' => (int) $row->login_required === 1,
        ];

        $trees = [];
        foreach ($rows->whereNull('parent_id') as $row) {
            // A database that ignores case also finds "Header"; it is the menu that was asked for.
            $trees[$group ?? $row->menu_group][] = $item($row) + ['child' => $rows->where('parent_id', $row->id)->map($item)->values()->all()];
        }

        return $trees;
    }
}
