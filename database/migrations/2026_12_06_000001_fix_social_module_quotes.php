<?php
/**
 * The seeded Social and Example QueryService modules compared group_name with "SocialLinks" in double quotes.
 * PostgreSQL reads a double-quoted word as a column name, so both modules failed there. This rewrites the
 * seeded text to single quotes on installed sites; a module someone has edited since is left alone.
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const OLD = 'group_name="SocialLinks"';

    private const NEW = "group_name='SocialLinks'";

    public function up(): void
    {
        if (! Schema::hasTable('modules')) {
            return;
        }
        foreach (['data_handler', 'query_statement'] as $column) {
            DB::table('modules')
                ->where($column, 'like', '%' . self::OLD . '%')
                ->get(['id', $column])
                ->each(function ($row) use ($column) {
                    DB::table('modules')->where('id', $row->id)
                        ->update([$column => str_replace(self::OLD, self::NEW, $row->{$column})]);
                });
        }
    }

    public function down(): void
    {
        // Nothing to undo: single quotes work on every database.
    }
};
