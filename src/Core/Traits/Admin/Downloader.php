<?php

namespace HashtagCms\Core\Traits\Admin;

use HashtagCms\Core\Attributes\AdminAction;

trait Downloader
{
    #[AdminAction('download')]
    public function download()
    {
        // The admin router has already checked the `download` permission on this module (#[AdminAction]).
        if (! $this->checkPolicy('download')) {
            return response(['error' => true, 'message' => "Sorry! You don't have permission"], 403);
        }

        if (! isset($this->dataSource)) {
            return response(['error' => true, 'message' => "I don't know. What to download."]);
        }

        //if everything is okay

        $csvExporter = new \Laracsv\Export();

        $dataWith = (isset($this->dataWith) && $this->dataWith != '') ? $this->dataWith : '';

        $source = $this->dataSource;

        $obj = ($dataWith != '') ? $source::with($dataWith) : new $source;
        $data = $obj->get();

        $fields = [];

        if ($data->count() > 0) {

            if (is_string($dataWith) && $dataWith !== '') {
                $dataWith = [$dataWith]; //convert it to array
            }

            //Make fields
            $firstRec = $data->first()->toArray();

            foreach ($firstRec as $key => $val) {
                if ($key != 'deleted_at' && $key != 'created_at' && $key != 'updated_at') {
                    if ($dataWith == '') {
                        array_push($fields, $key);
                    } elseif (is_array($dataWith) && ! in_array($key, $dataWith)) {
                        array_push($fields, $key);
                    }

                }
            }

            //if with
            if ($dataWith != '') {
                //Children keys
                foreach ($dataWith as $dKey => $dVal) {
                    $childKey = $dVal;
                    // The first record may have no such relation (no text in this language, no parent): use one that has it.
                    $currentRec = $firstRec[$dVal]
                        ?? $data->first(fn ($record) => ($record->getRelations()[$dVal] ?? null) !== null)?->getRelation($dVal)->toArray()
                        ?? [];
                    foreach ($currentRec as $key => $val) {
                        if ($key != 'deleted_at' && $key != 'created_at' && $key != 'updated_at' && $key != 'id') {
                            array_push($fields, $childKey.'.'.$key);
                        }
                    }
                }
            }

            if (isset($firstRec['created_at'])) {
                array_push($fields, 'created_at');
            }
            if (isset($firstRec['updated_at'])) {
                array_push($fields, 'updated_at');
            }

        }
        // <module>-<date>.csv, as in the Java edition (it was a bare time stamp, which said nothing about the content).
        $module = request()->module_info->controller_name ?? 'export';
        $csvExporter->build($data, $fields)->download($module.'-'.date('Y-m-d').'.csv');

    }
}
