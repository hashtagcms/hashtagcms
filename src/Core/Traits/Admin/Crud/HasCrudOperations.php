<?php

namespace HashtagCms\Core\Traits\Admin\Crud;

use HashtagCms\Core\Helpers\Message;
use HashtagCms\Core\Policies\RequiredRecords;
use HashtagCms\Events\CmsDataChanged;
use HashtagCms\Models\QueryLogger;

/**
 * Trait HasCrudOperations
 *
 * Provides standard CRUD controller methods (index, create, edit, show, destroy, search, publish)
 *
 * @package HashtagCms\Core\Traits\Admin\Crud
 */
trait HasCrudOperations
{
    /**
     * Display a listing of the resource.
     *
     * @param mixed $more Additional data to merge with the view data
     * @return \Illuminate\Http\Response
     */
    public function index($more = null)
    {

        if (!$this->checkPolicy('read')) {
            return htcms_admin_view('common.error', Message::getReadError(['backUrl' => $this->getBackURL()]));
        }

        $data = $this->getSegregatedData();

        if ($more != null) {
            $data = array_merge($data, $more);
        }

        //This is in Trait
        return $this->populate($data);
    }

    /**
     * Show the form for creating a new resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function create()
    {
        return $this->edit();
    }

    /**
     * Display the specified resource. Edit Alias
     *
     * @param int $id
     * @return \Illuminate\Http\Response
     */
    public function show($id)
    {
        return $this->edit($id);
    }

    /**
     * Show the form for editing the specified resource.
     *
     * @param int $id
     * @param int $param1
     * @return \Illuminate\Http\Response
     */
    public function edit($id = 0, $param1 = 0)
    {
        //Check if has pre edit
        if (method_exists($this, 'preEdit')) {
            $this->preEdit();
        }

        $dataSource = $this->getDataSource();
        $dataWith = $this->getDataWith();

        // A module without a data source (Settings, Layout, Localization, Pages Manager) is a menu of other modules:
        // it has nothing to add or edit. A typed /create or /edit URL goes to the module itself, not to an error page.
        if (empty($dataSource)) {
            return redirect($this->getBackURL());
        }
        // Nor does a module whose rows offer no edit (CMS Logs, Contacts, Subscribers, Comments): it has no form, and
        // the URL used to show a bare "There is some error" page.
        if (property_exists($this, 'actionFields') && ! in_array('edit', (array) $this->actionFields, true)) {
            return redirect($this->getBackURL());
        }

        $data['results'] = [];
        $data['actionPerformed'] = ($id > 0) ? 'edit' : 'add';
        $data['backURL'] = $this->getBackURL(false, $id);

        if ($id > 0) {
            $data['results'] = $dataSource::getById($id, $dataWith, $param1);
            $data['backURL'] = $this->getBackURL(true, $id);
        }

        if (!$this->checkPolicy('edit', $data['results'])) {
            return htcms_admin_view('common.error', Message::getWriteError(['backUrl' => $this->getBackURL()]));
        }

        $data['user_rights'] = $this->getUserRights();

        //In case if you want any extra;
        $extraData = $this->getExtraDataForEdit();

        if ($extraData != null) {
            $data = array_merge($data, $extraData);
        }
        $viewName = $this->getViewNames(request()->module_info, 'edit');

        return htcms_admin_view($viewName, $data);
    }

    /**
     * Does this module offer the action at all? A module lists the row actions it shows in {@code $actionFields} ('edit', 'delete'), and a module that shows a publish toggle lists
     * {@code publish_status} among its {@code $dataFields}. destroy() and publish() are inherited by every module, so without this check a module that offers neither (a read-only list,
     * an audit log) could still be made to delete or publish a row by anybody who may edit. A module that declares neither property keeps the old behaviour.
     *
     * @param string $action 'delete' or 'publish'
     */
    protected function moduleAllows(string $action): bool
    {
        if ($action === 'publish') {
            if (property_exists($this, 'dataFields') && is_array($this->dataFields)
                && str_contains(implode(' ', \Illuminate\Support\Arr::flatten($this->dataFields)), 'publish_status')) {
                return true;
            }
            if (! property_exists($this, 'actionFields')) {
                return ! (property_exists($this, 'dataFields') && is_array($this->dataFields));
            }

            return in_array('publish', (array) $this->actionFields, true);
        }

        if (! property_exists($this, 'actionFields')) {
            return true;
        }

        return in_array($action, (array) $this->actionFields, true);
    }

    /**
     * Remove the specified resource from storage.
     *
     * @param int $id
     * @return string JSON response
     */
    /** Fires a "sorted" CmsDataChanged for this module, with the posted order as data.order. */
    protected function fireSorted(mixed $order): void
    {
        CmsDataChanged::fireAdmin(CmsDataChanged::SORTED, $this->cmsEventResource(), null, ['order' => $order], null);
    }

    public function destroy($id)
    {
        if (! $this->moduleAllows('delete')) {
            return json_encode(['id' => $id, 'success' => 0, 'message' => Message::getDeleteError()]);
        }

        $dataSource = $this->getDataSource();
        $source = $dataSource::find($id);

        if ($source === null) {
            return json_encode(['id' => $id, 'success' => 0, 'message' => 'Record not found.']);
        }

        if (!$this->checkPolicy('delete', $source)) {
            return json_encode(['id' => $id, 'success' => 0, 'message' => Message::getDeleteError()]);
        }

        // Records HashtagCMS can't run without (record 1, a site's defaults, hooks/themes in use, core admin modules).
        if (($required = RequiredRecords::deleteDenied($source)) !== null) {
            return json_encode(['id' => $id, 'success' => 0, 'message' => ['status' => 403, 'title' => 'Not deleted', 'message' => $required]]);
        }

        QueryLogger::enableQueryLog();

        $before = $source->getAttributes();
        $isDeleted = $source->delete();
        if ($isDeleted) {
            CmsDataChanged::fireAdmin(CmsDataChanged::DELETED, $this->cmsEventResource(), $id, null, $before, $source);
        }
        $array = ['id' => $id, 'success' => $isDeleted, 'source' => $source];
        if (! $isDeleted) {
            // A model can refuse its own delete (a deleting listener returned false), e.g. a system site property.
            $array['message'] = ['status' => 400, 'title' => 'Not deleted',
                'message' => 'This record is used by HashtagCMS itself and cannot be deleted.'];
        }

        //Logging
        try {
            $queryLog = QueryLogger::getQueryLog();
            QueryLogger::log('delete', $queryLog, $source, (int)($id ?? 0));
        } catch (\Exception $exception) {
            info($exception->getMessage());
        }

        return json_encode($array);
    }

    /**
     * Search the specified resource.
     *
     * @return \Illuminate\Http\Response
     */
    public function search()
    {
        if (!$this->checkPolicy('read')) {
            return htcms_admin_view('common.error', Message::getReadError(['backUrl' => $this->getBackURL()]));
        }

        $data = $this->getSegregatedData();
        $collection = collect(request()->all());
        $filtered = $collection->except(['page']);
        $data['searchId'] = $filtered->all();

        //This is in Trait
        return $this->searchData($data);
    }

    /**
     * Toggle publish status of a resource
     *
     * @param int $id
     * @param int $status
     * @return \Illuminate\Http\JsonResponse
     */
    public function publish($id = 0, $status = 0)
    {
        if (! $this->moduleAllows('publish')) {
            return response()->json(Message::getWriteError(), 403);
        }

        $dataSource = $this->getDataSource();
        $source = $dataSource::find($id);

        if (!$this->checkPolicy('publish', $source)) {
            return response()->json(Message::getWriteError(), 403);
        }

        QueryLogger::enableQueryLog();

        $status = ($status == 0) ? 1 : 0;
        $where = $id;
        $saveData['publish_status'] = $status;

        $arrSaveData = ['model' => $this->dataSource, 'data' => $saveData];
        $this->cmsEventAction = $status == 1 ? CmsDataChanged::PUBLISHED : CmsDataChanged::UNPUBLISHED;
        $savedData = $this->saveData($arrSaveData, $where);

        $rData = [
            'id' => $id,
            'status' => $status,
            'meta' => $savedData,
        ];

        //Logging
        try {
            $queryLog = QueryLogger::getQueryLog();
            QueryLogger::log('publish', $queryLog, $rData, (int)$where);
        } catch (\Exception $exception) {
            info($exception->getMessage());
        }

        return response()->json($rData);
    }
}
