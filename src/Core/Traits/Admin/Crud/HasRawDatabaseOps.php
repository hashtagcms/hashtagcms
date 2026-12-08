<?php

namespace HashtagCms\Core\Traits\Admin\Crud;

use Illuminate\Support\Facades\DB;
use HashtagCms\Models\QueryLogger;

/**
 * Trait HasRawDatabaseOps
 *
 * Provides raw database operations that bypass Eloquent ORM
 * Useful for bulk operations, performance-critical updates, or legacy table operations
 *
 * @package HashtagCms\Core\Traits\Admin\Crud
 */
trait HasRawDatabaseOps
{
    /**
     * Insert data directly into a table
     *
     * @param string $table Table name
     * @param array $data Data to insert
     * @return bool Success status
     */
    protected function rawInsert($table = '', $data = [])
    {
        QueryLogger::enableQueryLog();
        DB::beginTransaction();

        $status = 0;

        try {
            $status = DB::table($table)->insert($data);
        } catch (\Exception $exception) {
            DB::rollBack();
            QueryLogger::log('rawInsert', 'raw insert failed', null, 0);
            return $status;
        }

        DB::commit();

        //Logging
        try {
            $queryLog = QueryLogger::getQueryLog();
            QueryLogger::log('rawInsert', $queryLog, $data, (int)$status);
        } catch (\Exception $exception) {
            info($exception->getMessage());
        }

        return $status;
    }

    /**
     * Delete data directly from a table
     *
     * @param string $table Table name
     * @param array $where Where conditions
     * @return int Number of rows deleted
     */
    protected function rawDelete($table = '', $where = [])
    {
        QueryLogger::enableQueryLog();
        DB::beginTransaction();

        $status = 0;

        try {
            $status = DB::table($table)->where($where)->delete();
        } catch (\Exception $exception) {
            DB::rollBack();
            QueryLogger::log('rawDelete', 'raw delete failed', null, 0);
            return $status;
        }

        DB::commit();

        //Logging
        try {
            $queryLog = QueryLogger::getQueryLog();
            QueryLogger::log('rawDelete', $queryLog, ['table' => $table, 'where' => $where], 0);
        } catch (\Exception $exception) {
            info($exception->getMessage());
        }

        return $status;
    }

    /**
     * Update data directly in a table
     *
     * @param string $table Table name
     * @param array $data Data to update
     * @param array $where Where conditions
     * @param bool $enableLog Whether to enable query logging
     * @return int Number of rows updated
     */
    protected function rawUpdate($table = '', $data = [], $where = [], $enableLog = true)
    {
        if ($enableLog) {
            QueryLogger::enableQueryLog();
        }

        $update = DB::table($table)
            ->where($where)
            ->update($data);

        //Logging
        if ($enableLog) {
            try {
                $queryLog = QueryLogger::getQueryLog();
                QueryLogger::log('rawUpdate', $queryLog, ['table' => $table, 'data' => $data, 'where' => $where], 0);
            } catch (\Exception $exception) {
                info($exception->getMessage());
            }
        }

        return $update;
    }

    /**
     * Bulk update position/index for a set of records in a single query.
     *
     * Instead of N individual UPDATE queries (one per row), this fires a single
     * CASE WHEN statement:
     *
     *   UPDATE `table`
     *   SET `positionColumn` = CASE `idColumn`
     *       WHEN 5 THEN 1
     *       WHEN 3 THEN 2
     *       WHEN 9 THEN 3
     *   END
     *   WHERE `idColumn` IN (5, 3, 9)
     *
     * @param string $table          Table name (e.g. 'cms_modules')
     * @param array  $rows           Array of [ ['id' => X, 'position' => Y], ... ]
     * @param string $idColumn       Primary key column name (default: 'id')
     * @param string $positionColumn Column to update                (default: 'position')
     * @return int   Number of affected rows
     */
    protected function bulkUpdateIndex(
        string $table,
        array  $rows,
        string $idColumn       = 'id',
        string $positionColumn = 'position'
    ): int {
        if (empty($rows)) {
            return 0;
        }

        // Searched CASE expression: SET position = CASE WHEN id = 5 THEN 1 ... END WHERE id IN (5, ...).
        // Ids and positions are cast to int and written inline, and names are quoted by the connection's own
        // grammar, so the statement runs on MySQL, MariaDB, PostgreSQL and SQLite alike (bound CASE values are
        // typed as text by PostgreSQL, and backticks are MySQL-only).
        $grammar = DB::connection()->getQueryGrammar();
        $id = $grammar->wrap($idColumn);
        $whens = [];
        $ids = [];
        foreach ($rows as $row) {
            $rowId = (int) $row[$idColumn];
            $whens[] = 'WHEN '.$id.' = '.$rowId.' THEN '.(int) $row[$positionColumn];
            $ids[] = $rowId;
        }

        $sql = sprintf(
            'UPDATE %s SET %s = CASE %s END WHERE %s IN (%s)',
            $grammar->wrapTable(str_replace('`', '', $table)),
            $grammar->wrap($positionColumn),
            implode(' ', $whens),
            $id,
            implode(', ', $ids)
        );
        $allBindings = [];

        $affected = 0;
        DB::beginTransaction();
        try {
            $affected = DB::affectingStatement($sql, $allBindings);
            DB::commit();
        } catch (\Exception $exception) {
            DB::rollBack();
            info("bulkUpdateIndex error: " . $exception->getMessage());
            throw $exception;
        }

        return $affected;
    }

    /**
     * General-purpose bulk UPDATE — handles composite WHERE keys and multiple SET columns.
     *
     * Collapses N rawUpdate() calls into a SINGLE SQL statement per updated column:
     *
     *   UPDATE `category_site`
     *   SET
     *     `position` = CASE
     *         WHEN `category_id` = ? AND `site_id` = ? THEN ?
     *         WHEN `category_id` = ? AND `site_id` = ? THEN ?
     *     END
     *   WHERE (`category_id` = ? AND `site_id` = ?)
     *      OR (`category_id` = ? AND `site_id` = ?)
     *
     * @param string $table   Table name
     * @param array  $items   Array of [ ['where' => [col => val, ...], 'data' => [col => val, ...]], ... ]
     * @return int   Number of affected rows
     */
    protected function bulkRawUpdate(string $table, array $items): int
    {
        if (empty($items)) {
            return 0;
        }

        // Derive column lists from the first item (all items must have the same shape)
        $dataKeys  = array_keys($items[0]['data']);
        $whereKeys = array_keys($items[0]['where']);

        // Column names are written into the SQL: refuse anything that is not a plain identifier
        foreach (array_merge($dataKeys, $whereKeys) as $column) {
            if (!is_string($column) || !preg_match('/^[A-Za-z_][A-Za-z0-9_]*$/', $column)) {
                throw new \InvalidArgumentException('Invalid column name.');
            }
        }
        foreach ($items as $item) {
            if (array_keys($item['data']) !== $dataKeys || array_keys($item['where']) !== $whereKeys) {
                throw new \InvalidArgumentException('Every item must have the same columns.');
            }
        }

        // ── SET  ─────────────────────────────────────────────────────────────
        // For each column being SET, build one CASE WHEN block:
        //   `position` = CASE WHEN `category_id` = ? AND `site_id` = ? THEN ? ... END
        $grammar = DB::connection()->getQueryGrammar();
        $setClauses   = [];
        $caseBindings = [];

        foreach ($dataKeys as $dataCol) {
            $whens = [];
            foreach ($items as $item) {
                $condParts = array_map(fn($wk) => $grammar->wrap($wk) . ' = ?', $whereKeys);
                foreach ($whereKeys as $wk) {
                    $caseBindings[] = $item['where'][$wk];
                }
                $value = $item['data'][$dataCol];
                // An int is written inline: PostgreSQL types a bound CASE result as text, which an int column refuses.
                if (is_int($value) || (is_string($value) && preg_match('/^(0|-?[1-9]\d{0,17})$/', $value))) {
                    $then = (string) (int) $value;
                } else {
                    $caseBindings[] = $value;
                    $then = '?';
                }
                $whens[] = 'WHEN ' . implode(' AND ', $condParts) . ' THEN ' . $then;
            }
            $setClauses[] = sprintf('%s = CASE %s END', $grammar->wrap($dataCol), implode(' ', $whens));
        }

        // ── WHERE ─────────────────────────────────────────────────────────────
        //   (`category_id` = ? AND `site_id` = ?) OR (`category_id` = ? AND `site_id` = ?)
        $whereParts    = [];
        $whereBindings = [];

        foreach ($items as $item) {
            $condParts = array_map(fn($wk) => $grammar->wrap($wk) . ' = ?', $whereKeys);
            foreach ($whereKeys as $wk) {
                $whereBindings[] = $item['where'][$wk];
            }
            $whereParts[] = '(' . implode(' AND ', $condParts) . ')';
        }

        $sql = sprintf(
            'UPDATE %s SET %s WHERE %s',
            $grammar->wrapTable($table),
            implode(', ', $setClauses),
            implode(' OR ', $whereParts)
        );

        $allBindings = array_merge($caseBindings, $whereBindings);

        QueryLogger::enableQueryLog();
        DB::beginTransaction();

        try {
            $affected = DB::affectingStatement($sql, $allBindings);
            DB::commit();
        } catch (\Exception $e) {
            DB::rollBack();
            QueryLogger::log('bulkRawUpdate', 'bulk raw update failed: ' . $e->getMessage(), $items, 0);
            throw $e;
        }

        try {
            $queryLog = QueryLogger::getQueryLog();
            QueryLogger::log('bulkRawUpdate', $queryLog, ['table' => $table, 'items' => $items], $affected);
        } catch (\Exception $e) {
            info($e->getMessage());
        }

        return $affected;
    }
}
