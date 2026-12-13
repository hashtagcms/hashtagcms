<?php
/**
 * The admin menu's section heading: HashtagCMS's own menu rows carry menu_group 'HashtagCMS', so the left menu can
 * show them under one heading, apart from the modules of the app that includes the CMS. A row with no menu_group is
 * drawn as before. Existing installs get the heading on their core rows; rows that already have a group are kept.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    /** The controller names of HashtagCMS's own menu rows (CmsModulesTableSeeder). */
    private const CORE = [
        'author',
        'blog',
        'category',
        'city',
        'cmslog',
        'cmsmodule',
        'comment',
        'contact',
        'country',
        'currency',
        'dashboard',
        'festival',
        'gallery',
        'homepage',
        'hook',
        'language',
        'layout',
        'localization',
        'module',
        'moduleproperty',
        'moduletype',
        'page',
        'platform',
        'role',
        'rolesright',
        'setting',
        'site',
        'siteprop',
        'staticmodule',
        'subscriber',
        'theme',
        'zone',
    ];

    public function up(): void
    {
        if (! Schema::hasTable('cms_modules')) {
            return;
        }
        if (! Schema::hasColumn('cms_modules', 'menu_group')) {
            Schema::table('cms_modules', function (Blueprint $table) {
                $table->string('menu_group', 50)->nullable()->after('package')->comment('Left menu section heading, e.g. HashtagCMS');
            });
        }
        DB::table('cms_modules')->whereNull('menu_group')->whereIn('controller_name', self::CORE)
            ->update(['menu_group' => 'HashtagCMS']);
    }

    public function down(): void
    {
        if (Schema::hasTable('cms_modules') && Schema::hasColumn('cms_modules', 'menu_group')) {
            Schema::table('cms_modules', function (Blueprint $table) {
                $table->dropColumn('menu_group');
            });
        }
    }
};
