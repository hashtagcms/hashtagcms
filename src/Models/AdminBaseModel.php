<?php

namespace HashtagCms\Models;

/***
 * AdminBaseModel
 * this is base admin model
 *
 */

use HashtagCms\Models\BaseModel;
use HashtagCms\Models\QueryLogger;
use Illuminate\Database\Eloquent\Attributes\CollectedBy;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Str;
use HashtagCms\Core\Utils\CacheKeys;
use InvalidArgumentException;
use ReflectionClass;

abstract class AdminBaseModel extends BaseModel
{
    public function __construct(array $attributes = [])
    {
        parent::__construct($attributes);
        $this->perPage = session(CacheKeys::CMS_RECORDS_PER_PAGE, config('hashtagcmsadmin.cmsInfo.records_per_page'));
    }

    /**
     * Override to prevent Laravel 13's HasCollection trait from trying to
     * instantiate this abstract class when walking the inheritance chain.
     */
    public function resolveCollectionFromAttribute(): ?string
    {
        try {
            $reflectionClass = new ReflectionClass(static::class);
            $attributes = $reflectionClass->getAttributes(CollectedBy::class);

            if (!empty($attributes[0])) {
                $args = $attributes[0]->getArguments();
                if (!empty($args[0])) {
                    return $args[0];
                }
            }
        } catch (\Throwable $e) {
            // Silently fail — returning null falls back to the default collection.
        }

        return null;
    }

    /**
     * Get Data from current model
     *
     * @param  string  $with
     * @param  array  $searchParams
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public static function getData($with = '', $searchParams = [], $where = [])
    {

        $obj = ($with != '') ? static::with($with) : new static;

        // Apply Contributor filter: Only show their own content
        $user = Auth::user();
        if ($user && $user->isContributor() && !$user->isAdmin()) {
            $tableName = $obj->getModel()->getTable();
            if (Schema::hasColumn($tableName, 'insert_by')) {
                $obj = $obj->where($tableName . '.insert_by', $user->id);
            } else if (Schema::hasColumn($tableName, 'user_id')) {
                $obj = $obj->where($tableName . '.user_id', $user->id);
            }
        }

        //add where condition
        if (count($searchParams) > 0) {


            foreach ($searchParams as $key => $searchParam) {

                switch ($key) {
                    case 'where':
                        $obj = $obj->where($searchParam[0], $searchParam[1], $searchParam[2]);
                        break;
                }

            }
        }

        if (count($where) > 0) {

            //array("field"=>"", "operator"=>"", "value"=>"")
            foreach ($where as $index => $item) {
                $obj = $obj->where($item['field'], $item['operator'], $item['value']);
            }
        }

        //Order by id desc
        $obj = $obj->orderBy($obj->getModel()->getKeyName(), 'DESC');

        $perPage = session(CacheKeys::CMS_RECORDS_PER_PAGE, config('hashtagcmsadmin.cmsInfo.records_per_page'));
        $res = $obj->paginate($perPage);

        return $res;
    }

    /**
     * @param  string  $with
     * @param  null  $field
     * @param  null  $opr
     * @param  null  $val
     * @return \Illuminate\Contracts\Pagination\LengthAwarePaginator
     */
    public static function searchData($with = '', $field = null, $opr = null, $val = null, $where = [])
    {
        $allowedOperators = ['=', '!=', '<>', '<', '>', '<=', '>=', 'like', 'like%', '%like%', 'not like'];
        $arr = [];

        if ($field !== null && $opr !== null && $val !== null) {
            $normalizedOpr = strtolower(trim((string) $opr));
            if (!in_array($normalizedOpr, $allowedOperators, true)) {
                throw new InvalidArgumentException("Invalid search operator.");
            }

            switch ($normalizedOpr) {
                case 'like%':
                    $val = $val . '%';
                    break;
                case '%like%':
                    $val = '%' . $val . '%';
                    break;
            }

            $opr = Str::contains($normalizedOpr, 'like') ? (str_starts_with($normalizedOpr, 'not ') ? 'not like' : 'like') : $normalizedOpr;
        }

        $modelInstance = new static;

        if (is_string($field) && Str::contains($field, '.')) {
            $parts = explode('.', $field, 2);
            $relationWhere = $parts[0];
            $column = $parts[1];

            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $relationWhere) || !preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $column)) {
                throw new InvalidArgumentException("Invalid search field.");
            }

            if (!method_exists($modelInstance, $relationWhere)) {
                throw new InvalidArgumentException("Invalid search relation.");
            }

            $relationObj = $modelInstance->{$relationWhere}();
            if (!$relationObj instanceof \Illuminate\Database\Eloquent\Relations\Relation) {
                throw new InvalidArgumentException("Invalid search relation.");
            }

            $relatedTable = $relationObj->getRelated()->getTable();
            if (in_array($column, $relationObj->getRelated()->getHidden(), true) || !Schema::hasColumn($relatedTable, $column)) {
                throw new InvalidArgumentException("Invalid search column.");
            }

            $perPage = session(CacheKeys::CMS_RECORDS_PER_PAGE, config('hashtagcmsadmin.cmsInfo.records_per_page'));

            $query = ($with != '') ? static::with($with) : static::query();

            // Apply Contributor filter on relation searches as well
            $user = Auth::user();
            if ($user && $user->isContributor() && !$user->isAdmin()) {
                $tableName = $modelInstance->getTable();
                if (Schema::hasColumn($tableName, 'insert_by')) {
                    $query = $query->where($tableName . '.insert_by', $user->id);
                } elseif (Schema::hasColumn($tableName, 'user_id')) {
                    $query = $query->where($tableName . '.user_id', $user->id);
                }
            }

            if (count($where) > 0) {
                foreach ($where as $item) {
                    $query = $query->where($item['field'], $item['operator'], $item['value']);
                }
            }

            return $query->whereHas($relationWhere, function ($q) use ($column, $opr, $val) {
                $q->where($column, $opr, $val);
            })->orderBy($modelInstance->getKeyName(), 'DESC')->paginate($perPage);

        } elseif (is_string($field)) {
            if (!preg_match('/^[a-zA-Z_][a-zA-Z0-9_]*$/', $field) || in_array($field, $modelInstance->getHidden(), true)
                || !Schema::hasColumn($modelInstance->getTable(), $field)) {
                throw new InvalidArgumentException("Invalid search column.");
            }

            $arr = ['where' => [$field, $opr, $val]];
        }

        return static::getData($with, $arr, $where);
    }

    /**
     * Find By Id
     *
     * @param  int  $id
     * @param  string  $with
     * @return array
     */
    public static function getById($id = 0, $with = '')
    {

        QueryLogger::enableQueryLog();

        if ($with != '') {
            $with = (is_array($with)) ? $with : [$with];
        }

        $obj = ($with != '') ? static::withoutGlobalScopes()->with($with) : new static;

        $data = $obj->findOrFail($id)->toArray();

        $queryLog = QueryLogger::getQueryLog();

        try {

            QueryLogger::log('editStart', $queryLog, $data, (int) $id);

        } catch (\Exception $exception) {

            info($exception->getMessage());

        }

        return $data;
    }

    /**
     * Get data as compatible to render combobox
     *
     * @param  array  $fileds
     * @param  string  $loadWith
     * @return AdminBaseModel[]|\Illuminate\Database\Eloquent\Collection
     */
    public function combo($fileds = [], $loadWith = 'lang')
    {

        if (method_exists($this, 'lang')) {
            if (count($fileds) > 0) {
                return self::all($fileds)->load($loadWith);
            } else {
                return self::all()->load($loadWith);
            }
        } else {
            if (count($fileds) > 0) {
                return self::all($fileds);
            } else {
                return self::all();
            }
        }

    }

    /**
     * Get all tables (Driver agnostic)
     * @return array
     */
    public static function getTables()
    {
        $connection = DB::connection();
        $driver = $connection->getDriverName();
        $tables = [];

        if ($driver === 'mongodb') {
            try {
                foreach ($connection->getMongoDB()->listCollections() as $collection) {
                    $tables[] = $collection->getName();
                }
            } catch (\Exception $e) {
                // Fallback
            }
        } elseif ($driver === 'sqlite') {
            $results = DB::select("SELECT name FROM sqlite_master WHERE type='table' AND name NOT LIKE 'sqlite_%'");
            foreach ($results as $row) {
                $tables[] = $row->name;
            }
        } elseif ($driver === 'pgsql') {
            $results = DB::select("SELECT tablename FROM pg_catalog.pg_tables WHERE schemaname = 'public'");
            foreach ($results as $row) {
                $tables[] = $row->tablename;
            }
        } else {
            // MySQL/MariaDB
            $results = DB::select('SHOW TABLES');
            foreach ($results as $row) {
                // Determine the key (e.g. "Tables_in_database")
                $rowArray = (array) $row;
                $tables[] = array_shift($rowArray);
            }
        }
        return $tables;
    }

    /**
     * Get Enum Values from any table.
     *
     * Table and field names are validated against the live schema before use
     * (PDO cannot parameterize SQL identifiers, so whitelist validation is the
     * correct defence). Backtick-quoting is applied as a second layer.
     *
     * @throws InvalidArgumentException if table or field cannot be found in the schema.
     */
    public static function getEnumValues(?string $table = null, ?string $field = null): array
    {
        $enum = [];

        if (empty($table) || empty($field)) {
            return $enum;
        }

        // Whitelist: confirm the table exists in the current schema.
        if (!Schema::hasTable($table)) {
            throw new InvalidArgumentException("getEnumValues: table '{$table}' does not exist.");
        }

        // Whitelist: confirm the column exists in that table.
        if (!Schema::hasColumn($table, $field)) {
            throw new InvalidArgumentException("getEnumValues: column '{$field}' does not exist in table '{$table}'.");
        }

        $driver = DB::connection()->getDriverName();

        // SQLite and PostgreSQL have no enum: Laravel's enum() becomes a CHECK constraint holding the values.
        if ($driver === 'sqlite') {
            $sql = (string) DB::table('sqlite_master')->where('type', 'table')->where('name', $table)->value('sql');
            $pattern = '/CHECK\s*\(\s*["`]?' . preg_quote($field, '/') . '["`]?\s+in\s*\(([^)]*)\)/i';

            return preg_match($pattern, $sql, $m) ? static::quotedValues($m[1]) : $enum;
        }
        if ($driver === 'pgsql') {
            $definitions = DB::select(
                "SELECT pg_get_constraintdef(c.oid) AS def FROM pg_constraint c JOIN pg_class t ON t.oid = c.conrelid "
                . "WHERE t.relname = ? AND c.contype = 'c'",
                [$table]
            );
            foreach ($definitions as $row) {
                if (preg_match('/[("]' . preg_quote($field, '/') . '"?\)?::/', $row->def) || str_contains($row->def, '"' . $field . '"')) {
                    return static::quotedValues($row->def);
                }
            }

            return $enum;
        }
        if ($driver !== 'mysql' && $driver !== 'mariadb') {
            return $enum;
        }

        // Backtick-quote the validated identifier; use a binding for the field value.
        $type = DB::select('SHOW COLUMNS FROM `' . $table . '` WHERE Field = ?', [$field]);

        if (!empty($type)) {
            preg_match('/^enum\((.*)\)$/', $type[0]->Type, $matches);
            foreach (explode(',', $matches[1] ?? '') as $value) {
                $enum[] = trim($value, "'");
            }
        }

        return $enum;
    }

    /** The single-quoted values in a definition such as `'Visitor','Staff'`, in order and without repeats. */
    protected static function quotedValues(string $definition): array
    {
        preg_match_all("/'((?:[^']|'')*)'/", $definition, $m);

        return array_values(array_unique(array_filter(array_map(fn ($v) => str_replace("''", "'", $v), $m[1]), 'strlen')));
    }
}
