<?php
/**
 * The admin's Download button needs the `download` permission (it used to need `read`).
 * An installed site gets the permission here, given to every role that already has `read`, so nothing changes for anyone.
 * A fresh install has no permissions yet when this runs; the seed adds `download` there.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions') || ! Schema::hasTable('permission_role')) {
            return;
        }
        if (DB::table('permissions')->count() === 0 || DB::table('permissions')->where('name', 'download')->exists()) {
            return;
        }

        $now = now();
        // An explicit id: on PostgreSQL the seeded rows carry their own ids, so the sequence may be behind.
        $downloadId = ((int) DB::table('permissions')->max('id')) + 1;
        DB::table('permissions')->insert([
            'id' => $downloadId,
            'name' => 'download',
            'label' => 'Download Access',
            'created_at' => $now,
            'updated_at' => $now,
        ]);

        // PostgreSQL: the explicit id above does not move the sequence, so the next permission an admin adds
        // would reuse it.
        \HashtagCms\Core\Utils\IdSequence::sync('permissions');

        $readId = DB::table('permissions')->where('name', 'read')->value('id');
        if ($readId === null) {
            return;
        }
        $roleIds = DB::table('permission_role')->where('permission_id', $readId)->pluck('role_id');
        foreach ($roleIds as $roleId) {
            DB::table('permission_role')->insert(['permission_id' => $downloadId, 'role_id' => $roleId]);
        }
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $id = DB::table('permissions')->where('name', 'download')->value('id');
        if ($id !== null) {
            DB::table('permission_role')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
