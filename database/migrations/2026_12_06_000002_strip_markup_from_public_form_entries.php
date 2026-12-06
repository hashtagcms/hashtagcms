<?php
/**
 * Contacts and comments come from public forms, and the admin lists show their values as HTML. The forms now keep
 * plain text only; this removes markup that older versions saved in the short fields (name, email, phone).
 */

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

return new class extends Migration
{
    private const FIELDS = [
        'contacts' => ['name', 'email', 'phone'],
        'comments' => ['name', 'email'],
    ];

    public function up(): void
    {
        foreach (self::FIELDS as $table => $columns) {
            if (! Schema::hasTable($table)) {
                continue;
            }
            $columns = array_values(array_filter($columns, fn ($c) => Schema::hasColumn($table, $c)));
            if ($columns === []) {
                continue;
            }
            DB::table($table)->where(function ($q) use ($columns) {
                foreach ($columns as $column) {
                    $q->orWhere($column, 'like', '%<%');
                }
            })->orderBy('id')->chunkById(200, function ($rows) use ($table, $columns) {
                foreach ($rows as $row) {
                    $update = [];
                    foreach ($columns as $column) {
                        if ($row->{$column} !== null && str_contains($row->{$column}, '<')) {
                            $update[$column] = trim(strip_tags($row->{$column}));
                        }
                    }
                    if ($update !== []) {
                        DB::table($table)->where('id', $row->id)->update($update);
                    }
                }
            });
        }
    }

    public function down(): void
    {
        // The removed markup is not kept.
    }
};
