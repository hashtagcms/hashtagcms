<?php

namespace HashtagCms\Core\Utils;

use Illuminate\Support\Facades\DB;

/**
 * Id counters that work on every supported database.
 *
 * The seed writes rows with fixed ids. MySQL and SQLite move their counters past those by themselves; PostgreSQL
 * does not, so without {@see syncAll()} the first row an admin adds after install reuses id 1 and fails with a
 * duplicate key. The Java edition does the same after its seed (SqlDialect.syncIdSequence).
 */
final class IdSequence
{
    /**
     * New rows in $table get ids from $next on (or past the highest id, when that is higher). MySQL/MariaDB and
     * PostgreSQL only; SQLite keeps its own counter.
     */
    public static function startAt(string $table, int $next, ?string $connection = null): void
    {
        $db = DB::connection($connection);
        $driver = $db->getDriverName();
        $quoted = $db->getQueryGrammar()->wrapTable($table);

        if ($driver === 'mysql' || $driver === 'mariadb') {
            $db->statement("ALTER TABLE {$quoted} AUTO_INCREMENT = " . max(1, $next));
        } elseif ($driver === 'pgsql') {
            $db->select(
                "SELECT setval(pg_get_serial_sequence(?, 'id'), GREATEST(?, (SELECT COALESCE(MAX(id), 0) + 1 FROM {$quoted})), false)",
                [$table, max(1, $next)]
            );
        }
    }

    /**
     * PostgreSQL: moves every table's id sequence past the table's highest id. Does nothing on other databases.
     */
    public static function syncAll(?string $connection = null): void
    {
        $db = DB::connection($connection);
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }

        $rows = $db->select(
            "SELECT c.table_name AS name FROM information_schema.columns c "
            . "WHERE c.table_schema = current_schema() AND c.column_name = 'id' "
            . "AND (c.column_default LIKE 'nextval(%' OR c.is_identity = 'YES')"
        );
        foreach ($rows as $row) {
            self::sync($row->name, $connection);
        }
    }

    /** PostgreSQL: moves one table's id sequence past its highest id. Does nothing on other databases. */
    public static function sync(string $table, ?string $connection = null): void
    {
        $db = DB::connection($connection);
        if ($db->getDriverName() !== 'pgsql') {
            return;
        }
        $seq = $db->selectOne("SELECT pg_get_serial_sequence(?, 'id') AS seq", [$table])?->seq;
        if ($seq === null) {
            return;
        }
        $quoted = $db->getQueryGrammar()->wrapTable($table);
        $max = (int) $db->selectOne("SELECT COALESCE(MAX(id), 0) AS m FROM {$quoted}")->m;
        // The sequence name comes from PostgreSQL itself (schema-qualified and already quoted where needed).
        $state = $db->selectOne("SELECT last_value, is_called FROM {$seq}");
        $current = (int) $state->last_value + ($state->is_called ? 1 : 0);
        // Never below the counter's current next value, so a table that starts at 5000 stays there.
        $db->select('SELECT setval(?, ?, false)', [$seq, max($max + 1, $current, 1)]);
    }
}
