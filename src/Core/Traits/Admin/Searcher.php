<?php

namespace HashtagCms\Core\Traits\Admin;

trait Searcher
{
    public function searchData($data)
    {

        if (! $this->checkPolicy('read')) {

            //@todo: Get this message from common place
            $errorData['errorTitle'] = 'Access Denied';
            $errorData['errorMessage'] = "Sorry! You don't have permission to view this page.";

            return htcms_admin_view('common.error', $errorData);

        }

        $source = $data['dataSource'];

        $sourceWith = $data['dataWith'];

        $where = $data['dataWhere'];

        $fields = $data['dataFields'];

        $actionFields = $data['actionFields'];

        if ($source != null) {

            $all = request()->all();
            $segments = request()->segments();

            // /admin/controller/search/id == 4 segements
            if (count($segments) == 4 && is_numeric($segments[3])) {

                $q = $segments[3];
                //get primary key here
                $paginator = $source::searchData($sourceWith, 'id', '=', $q, $where);
                $data['searchParams'] = ['q' => $q, 'o' => '=', 'f' => 'id'];

            } elseif (isset($all['q'])) {

                $arr = json_decode(urldecode($all['q']));
                $data['searchParams'] = $arr;

                // Only a column the listing shows (or the id) can be searched, so the search box can't probe
                // columns that are never displayed, such as password hashes or tokens (Java parity).
                if (is_object($arr) && isset($arr->f, $arr->o, $arr->q) && is_string($arr->f)
                    && self::isSearchableField($arr->f, (array) $fields)) {
                    $paginator = $source::searchData($sourceWith, $arr->f, $arr->o, $arr->q, $where);
                } else {
                    $paginator = $source::getData($sourceWith, [], $where);
                }

            } else {

                $paginator = $source::getData($sourceWith, [], $where);

            }

            $data['paginator'] = $paginator;

            if (count($actionFields) > 0) {
                array_push($fields, htcms_admin_config('action_field_title'));
            }

            $data['fieldsName'] = $fields;
            $data['actionFields'] = $actionFields;

        } else {

            $data['paginator'] = null;
            $data['fieldsName'] = null;

        }

        $viewName = $this->getViewNames(request()->module_info, 'listing');

        if (request()->get('asJson') == 'true') {
            return $data;
        }

        return $this->viewNow($viewName, $data, false);

    }

    /** Whether $field is the id or one of the listing's columns (a plain name, a field's `key`, or an `as` alias). */
    protected static function isSearchableField(string $field, array $fields): bool
    {
        if (strcasecmp($field, 'id') === 0) {
            return true;
        }
        foreach ($fields as $item) {
            $key = is_array($item) ? ($item['key'] ?? null) : $item;
            if (!is_string($key) || $key === '') {
                continue;
            }
            $parts = preg_split('/\s+as\s+/i', $key, 2);
            if (strcasecmp(trim($parts[0]), $field) === 0 || (isset($parts[1]) && strcasecmp(trim($parts[1]), $field) === 0)) {
                return true;
            }
        }

        return false;
    }
}
