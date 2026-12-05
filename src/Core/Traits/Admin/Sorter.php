<?php

namespace HashtagCms\Core\Traits\Admin;

trait Sorter
{
    public function sortNow($data = [])
    {

        $source = $data['dataSource'];

        $sourceWith = $data['dataWith'];

        $fields = $data['dataFields'];

        $actionFields = $data['actionFields'];

        if ($source != null) {

            $data['paginator'] = $source::getData($sourceWith);

            if (count($actionFields) > 0) {
                array_push($fields, htcms_admin_config('action_field_title'));
            }

            $data['fieldsName'] = $fields;
            $data['actionFields'] = $actionFields;
            $data['showAddMore'] = false;

        } else {

            $data['paginator'] = null;
            $data['fieldsName'] = null;

        }

        //check here if module has in own folder
        $viewName = $this->getViewNames(request()->module_info, 'sorter');

        return $this->viewNow($viewName, $data, false);

    }
}
