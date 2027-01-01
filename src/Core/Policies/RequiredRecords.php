<?php

namespace HashtagCms\Core\Policies;

use HashtagCms\Models\CategoryProp;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

/**
 * Records HashtagCMS can't run without, which no one may delete from the admin:
 *
 * - record 1 of sites, users, langs and platforms (the installer, the cms:* commands and fallbacks use them);
 * - what a site uses as its default: language, platform, theme and category;
 * - a theme that a category still uses, a hook that a module placement or a theme still uses;
 * - a category property that categories of another site have (all sites share the properties);
 * - a menu item that still has items inside it;
 * - the core admin modules (and the menus that hold them), without which you could lock yourself out.
 *
 * The Java edition has the same rules (org.hashtagcms.admin.service.RequiredRecords).
 */
class RequiredRecords
{
    /** Admin modules (cms_modules.controller_name) the admin can't work without. */
    public const CORE_ADMIN_MODULES = ['dashboard', 'site', 'cmsmodule', 'author', 'role', 'rolesright'];

    /** Why this record may not be deleted, or null when it may. */
    public static function deleteDenied(Model $record): ?string
    {
        return self::deleteDeniedFor($record->getTable(), $record->getKey());
    }

    /** {@see deleteDenied} by table name and id. */
    public static function deleteDeniedFor(string $table, mixed $id): ?string
    {
        if ($id === null || ! is_numeric($id)) {
            return null;
        }
        $id = (int) $id;

        try {
            return match ($table) {
                'sites' => $id === 1 ? 'Site 1 is the main site: the installer and the cms commands use it. It can\'t be deleted.' : null,
                'users' => $id === 1 ? 'User 1 is the first admin account: the installer uses it. It can\'t be deleted.' : null,
                'langs' => $id === 1
                    ? 'Language 1 is the base language: HashtagCMS falls back to it. It can\'t be deleted.'
                    : self::siteDefault('lang_id', $id, 'language'),
                'platforms' => $id === 1
                    ? 'Platform 1 is the base platform: HashtagCMS falls back to it. It can\'t be deleted.'
                    : self::siteDefault('platform_id', $id, 'platform'),
                'categories' => self::siteDefault('category_id', $id, 'category'),
                'themes' => self::siteDefault('theme_id', $id, 'theme') ?? self::themeInUse($id),
                'hooks' => self::hookInUse($id),
                'category_props' => self::categoryPropertyInUse($id),
                'menu_managers' => self::menuItemWithChildren($id),
                'cms_modules' => self::coreModule($id),
                default => null,
            };
        } catch (\Throwable $e) {
            // A table missing on an old install must not stop deletes it has nothing to do with.
            return null;
        }
    }

    private static function siteDefault(string $column, int $id, string $what): ?string
    {
        $sites = DB::table('sites')->where($column, $id)->whereNull('deleted_at')->orderBy('id')->pluck('name')->all();
        if ($sites === []) {
            return null;
        }

        return "This {$what} is the default {$what} of " . implode(', ', $sites)
            . ". Choose another default {$what} for the site first.";
    }

    private static function themeInUse(int $id): ?string
    {
        $count = DB::table('category_site')->where('theme_id', $id)->whereNull('deleted_at')->count();

        return $count > 0
            ? "This theme is still used by {$count} " . ($count === 1 ? 'category' : 'categories')
                . '. Give those categories another theme first.'
            : null;
    }

    private static function hookInUse(int $id): ?string
    {
        $hook = DB::table('hooks')->where('id', $id)->first();
        if ($hook === null) {
            return null;
        }
        $used = [];
        $placements = DB::table('module_site')->where('hook_id', $id)->whereNull('deleted_at')->count();
        if ($placements > 0) {
            $used[] = $placements . ' module ' . ($placements === 1 ? 'placement' : 'placements');
        }
        if (! empty($hook->alias)) {
            $marker = 'cms.hook.' . $hook->alias . '}';
            $themes = DB::table('themes')->whereNull('deleted_at')->orderBy('id')->get(['name', 'skeleton'])
                ->filter(fn ($t) => str_contains((string) $t->skeleton, $marker))->pluck('name')->all();
            if ($themes !== []) {
                $used[] = (count($themes) === 1 ? 'the theme ' : 'the themes ') . implode(', ', $themes);
            }
        }

        return $used === [] ? null
            : 'This hook is still used by ' . implode(' and ', $used) . '. Remove it from those first.';
    }

    private static function categoryPropertyInUse(int $id): ?string
    {
        $sites = CategoryProp::find($id)?->otherSites((int) htcms_get_siteId_for_admin()) ?? [];

        return $sites === [] ? null
            : 'This property is also used on ' . implode(', ', $sites) . '. To stop using it on this site only, edit it and unselect its categories and platforms.';
    }

    private static function menuItemWithChildren(int $id): ?string
    {
        return DB::table('menu_managers')->where('parent_id', $id)->whereNull('deleted_at')->exists()
            ? 'This menu item still has items inside it. Move or delete them first, or unpublish it to hide them all.'
            : null;
    }

    private static function coreModule(int $id): ?string
    {
        $module = DB::table('cms_modules')->where('id', $id)->first();
        if ($module === null) {
            return null;
        }
        $message = 'This admin module is part of HashtagCMS itself: without it you could lock yourself out of the admin. It can\'t be deleted.';
        if (in_array(strtolower((string) $module->controller_name), self::CORE_ADMIN_MODULES, true)) {
            return $message;
        }
        $children = DB::table('cms_modules')->where('parent_id', $id)->whereNull('deleted_at')
            ->whereIn(DB::raw('LOWER(controller_name)'), self::CORE_ADMIN_MODULES)->pluck('name')->all();

        return $children === [] ? null
            : 'This admin menu holds ' . implode(', ', $children) . ', which HashtagCMS needs. It can\'t be deleted.';
    }
}
