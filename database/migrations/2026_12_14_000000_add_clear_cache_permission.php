<?php
/**
 * The private cache API (/api/hashtagcms/private/cache/v1/*) also lets in a Staff user whose role has `clear-cache`.
 * An installed site gets the permission here, given to no role, so nobody gains access until an admin gives it.
 * A fresh install has no permissions yet when this runs; the seed adds `clear-cache` there.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    public function up(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        if (DB::table('permissions')->count() === 0 || DB::table('permissions')->where('name', 'clear-cache')->exists()) {
            return;
        }

        $now = now();
        // An explicit id: on PostgreSQL the seeded rows carry their own ids, so the sequence may be behind.
        DB::table('permissions')->insert([
            'id' => ((int) DB::table('permissions')->max('id')) + 1,
            'name' => 'clear-cache',
            'label' => 'Clear Cache Access',
            'created_at' => $now,
            'updated_at' => $now,
        ]);
        \HashtagCms\Core\Utils\IdSequence::sync('permissions');
    }

    public function down(): void
    {
        if (! Schema::hasTable('permissions')) {
            return;
        }
        $id = DB::table('permissions')->where('name', 'clear-cache')->value('id');
        if ($id !== null) {
            DB::table('permission_role')->where('permission_id', $id)->delete();
            DB::table('permissions')->where('id', $id)->delete();
        }
    }
};
