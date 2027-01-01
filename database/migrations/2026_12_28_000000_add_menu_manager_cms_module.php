<?php
/**
 * Adds the "Menu Manager" admin module (controller `menumanager`) under Layout on an installed site.
 * A fresh install has no admin modules yet when this runs; CmsModulesTableSeeder adds the row there.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const SUB_TITLE = 'Manage the menus of your website';

    public function up(): void
    {
        if (! Schema::hasTable('cms_modules')) {
            return;
        }
        if (DB::table('cms_modules')->count() === 0
            || DB::table('cms_modules')->where('controller_name', 'menumanager')->exists()) {
            return;
        }

        // The menu has two levels: if Layout was moved under another item, sit next to it.
        $layout = DB::table('cms_modules')->where('controller_name', 'layout')->first();
        $parentId = $layout === null ? 0 : ((int) $layout->parent_id ?: $layout->id);

        $now = now();
        // An explicit id: on PostgreSQL the seeded rows carry their own ids, so the sequence may be behind.
        DB::table('cms_modules')->insert([
            'id' => ((int) DB::table('cms_modules')->max('id')) + 1,
            'name' => 'Menu Manager',
            'controller_name' => 'menumanager',
            'parent_id' => $parentId,
            'sub_title' => self::SUB_TITLE,
            'icon_css' => 'fa fa-bars',
            'position' => 34,
            'menu_group' => 'HashtagCMS',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        \HashtagCms\Core\Utils\IdSequence::sync('cms_modules');
    }

    public function down(): void
    {
        if (Schema::hasTable('cms_modules')) {
            // Staff rights on the module (cms_permissions) go with it: the foreign key cascades.
            // A row that the site had before this migration (another sub_title) stays.
            DB::table('cms_modules')->where('controller_name', 'menumanager')->where('sub_title', self::SUB_TITLE)->delete();
        }
    }
};
