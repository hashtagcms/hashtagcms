<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/**
 * A package migration that writes data which needs the core seed: a module and a permission for user 1. Before
 * the install order was fixed it failed the foreign key on a fresh install (the seed had not run yet).
 */
return new class extends Migration
{
    public function up(): void
    {
        $id = DB::table('cms_modules')->insertGetId([
            'name' => 'Sample Things', 'display_name' => 'Sample Things',
            'controller_name' => 'sample-package/things', 'parent_id' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('cms_permissions')->insert(['module_id' => $id, 'user_id' => 1, 'readonly' => 0]);
    }

    public function down(): void
    {
        $id = DB::table('cms_modules')->where('controller_name', 'sample-package/things')->value('id');
        DB::table('cms_permissions')->where('module_id', $id)->delete();
        DB::table('cms_modules')->where('id', $id)->delete();
    }
};
