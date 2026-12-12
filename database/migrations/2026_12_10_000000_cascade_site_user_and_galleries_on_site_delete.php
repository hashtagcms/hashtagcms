<?php
/**
 * Deleting a site removed its rows in every site table except site_user (which staff can use the site) and galleries,
 * which had no foreign key to sites. A leftover site_user row could even give a staff member a later site that gets
 * the same id (SQLite reuses ids). Rows already pointing at a deleted site are removed first, then both tables get
 * a site_id foreign key with ON DELETE CASCADE, as the other site tables have. Gallery files on disk are not touched.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const TABLES = ['site_user', 'galleries'];

    public function up(): void
    {
        foreach (self::TABLES as $table) {
            if (! Schema::hasTable($table) || ! Schema::hasTable('sites') || $this->hasSiteForeignKey($table)) {
                continue;
            }
            // Rows of sites deleted before this release: without this the foreign key can't be added.
            DB::table($table)->whereNotIn('site_id', DB::table('sites')->select('id'))->delete();

            Schema::table($table, function (Blueprint $t) use ($table) {
                $t->foreign('site_id', "{$table}_site_id_foreign")->references('id')->on('sites')->cascadeOnDelete();
            });
        }
    }

    public function down(): void
    {
        foreach (self::TABLES as $table) {
            if (Schema::hasTable($table) && $this->hasSiteForeignKey($table)) {
                Schema::table($table, function (Blueprint $t) use ($table) {
                    $t->dropForeign(['site_id']);
                });
            }
        }
    }

    private function hasSiteForeignKey(string $table): bool
    {
        foreach (Schema::getForeignKeys($table) as $fk) {
            if (($fk['foreign_table'] ?? null) === 'sites' && in_array('site_id', $fk['columns'] ?? [], true)) {
                return true;
            }
        }

        return false;
    }
};
