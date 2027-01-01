<?php
/**
 * Adds the "Category Property Mapping" admin module (controller `categorypropertymapping`) under Categories on an installed site.
 * A fresh install has no admin modules yet when this runs; CmsModulesTableSeeder adds the row there.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('cms_modules')) {
            return;
        }
        if (DB::table('cms_modules')->count() === 0
            || DB::table('cms_modules')->where('controller_name', 'categorypropertymapping')->exists()) {
            return;
        }

        // The menu has two levels: if Categories was moved under another item, sit next to it.
        $category = DB::table('cms_modules')->where('controller_name', 'category')->first();
        $parentId = $category === null ? 0 : ((int) $category->parent_id ?: $category->id);

        $now = now();
        // An explicit id: on PostgreSQL the seeded rows carry their own ids, so the sequence may be behind.
        DB::table('cms_modules')->insert([
            'id' => ((int) DB::table('cms_modules')->max('id')) + 1,
            'name' => 'Category Property Mapping',
            'controller_name' => 'categorypropertymapping',
            'parent_id' => $parentId,
            'sub_title' => 'Manage which categories have a property',
            'icon_css' => 'fa fa-link',
            'position' => 33,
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
            DB::table('cms_modules')->where('controller_name', 'categorypropertymapping')->delete();
        }
    }
};
