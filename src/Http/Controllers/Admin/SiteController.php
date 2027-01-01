<?php

namespace HashtagCms\Http\Controllers\Admin;

use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Core\Policies\RequiredRecords;

use HashtagCms\Core\Attributes\ChangesData;

use Illuminate\Http\Request;
use Illuminate\Validation\Rule;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Models\Category;
use HashtagCms\Models\CategoryCategoryProp;
use HashtagCms\Models\CategoryLang;
use HashtagCms\Models\CategorySite;
use HashtagCms\Models\Country;
use HashtagCms\Models\CountryLang;
use HashtagCms\Models\Currency;
use HashtagCms\Models\Hook;
use HashtagCms\Models\Lang;
use HashtagCms\Models\Module;
use HashtagCms\Models\ModuleProp;
use HashtagCms\Models\ModulePropLang;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Site;
use HashtagCms\Models\SiteProp;
use HashtagCms\Models\StaticModuleContent;
use HashtagCms\Models\StaticModuleContentLang;
use HashtagCms\Models\Theme;
use HashtagCms\Models\Zone;
use HashtagCms\Services\SiteCloner\CategoryPropertyCopier;

class SiteController extends BaseAdminController
{
    // site/cloneSiteAsync + site/getCloneStatus/{jobId}: the Site Cloner screen clones on the queue.
    use AsyncSiteCloning;

    protected $dataFields = ['id', 'name', 'lang.title as title', 'domain', 'context'];

    protected $dataSource = Site::class;

    protected $dataWith = ['lang', 'category', 'theme', 'platform'];

    protected $minResults = 1;

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $moreActionFields = [
        [
            'label' => 'Site Settings',
            'icon_css' => 'fa fa-cogs',
            'action' => 'settings',
            'action_append_field' => 'id'
        ],

        /*
        [
            'label' => 'Show all info',
            'css' => 'js_ajax',
            'icon_css' => 'fa fa-info-circle',
            'hrefAttributes' => ['data-info' => 'site', 'data-editable' => false, 'data-excludefields' => ['lang', 'category', 'theme', 'platform']],
            'action' => 'showinfo',
            'action_append_field' => 'id',
        ]
        */
    ];

    protected $bindDataWithAddEdit = [
        'languages' => ['dataSource' => Lang::class, 'method' => 'combo'],
        'countries' => ['dataSource' => CountryLang::class, 'method' => 'all'],
        'currencies' => ['dataSource' => Currency::class, 'method' => 'all'],
    ];

    protected $moreActionBarItems = [
        [
            'label' => 'Clone Site',
            'as' => 'icon',
            'icon_css' => 'fa fa-copy',
            'action' => 'site/copysite',
        ],
    ];

    /**
     * @return \Illuminate\Http\RedirectResponse|mixed
     */
    public function store(Request $request)
    {

        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }

        $rules = [
            'name' => 'required|max:100|string',
            'category_id' => 'nullable|numeric',
            'theme_id' => 'nullable|numeric',
            'lang_id' => 'nullable|numeric',
            'under_maintenance' => 'nullable|integer',
            'domain' => ['required', 'max:255', 'string', Rule::unique('sites')->whereNull('deleted_at')->ignore($request->input('id', 0))],
            'context' => ['required', 'max:40', 'string', Rule::unique('sites')->whereNull('deleted_at')->ignore($request->input('id', 0))],
            'favicon' => 'nullable|file',
            'lang_count' => 'nullable|numeric',
            'lang_title' => 'required|max:255|string',
        ];

        $validator = Validator::make($request->all(), $rules);

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        $data = $request->all();

        $module_name = request()->module_info->controller_name;

        $saveData['name'] = $data['name'];
        $saveData['domain'] = $data['domain'];
        $saveData['context'] = $data['context'];
        $saveData['under_maintenance'] = $data['under_maintenance'] ?? 0;

        $saveData['category_id'] = $data['category_id'] ?? 0;
        $saveData['theme_id'] = $data['theme_id'] ?? 0;
        $saveData['lang_id'] = $data['lang_id'] ?? 0;
        $saveData['platform_id'] = $data['platform_id'] ?? 0;
        $saveData['country_id'] = $data['country_id'] ?? 0;
        $saveData['currency_id'] = $data['currency_id'] ?? 0;

        $langData['title'] = $data['lang_title'];

        $icon = $this->upload($module_name, request()->file('favicon'));

        if ($data['favicon_deleted'] != '0') {
            $saveData['favicon'] = '';
        }

        if ($icon != null) {
            $saveData['favicon'] = $icon;
        }

        $arrLangData = ['data' => $langData];

        $arrSaveData = ['model' => $this->dataSource, 'data' => $saveData];


        if (($data['actionPerformed'] ?? '') == 'edit') {

            $where = $data['id'];
            //This is in base controller
            $savedData = $this->saveDataWithLang($arrSaveData, $arrLangData, $where);

        } else {
            //At the time of creation

            //This is in base controller
            $savedData = $this->saveDataWithLang($arrSaveData, $arrLangData);

        }

        $viewData['id'] = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL'] = $data['backURL'] ?? null;
        $viewData['isSaved'] = $savedData['isSaved'];

        // Clear cache if saved
        if ($savedData['isSaved']) {
            $context = $data['context'] ?? '';
            if (!empty($context)) {
                Site::clearConfigCache($viewData['id']);
            }
        }

        return htcms_admin_view('site.saveinfo', $viewData);
    }

    /**
     * Get settings setting
     *
     * @param  int  $id
     * @param  string  $tab
     * @return mixed
     */
    public function settings($id = 1, $tab = 'platforms')
    {

        if (!$this->checkPolicy('read')) {
            return htcms_admin_view('common.error', Message::getReadError());
        }
        if ($denied = $this->siteAccessDenied($id)) {
            return $denied;
        }

        $siteInfo = Site::allInfo($id);

        $tab = (empty($tab)) ? 'platforms' : $tab;

        $viewData['siteInfo'] = $siteInfo;
        $viewData['tabs'] = [
            'Platforms',
            'Hooks',
            'Languages',
            'Zones',
            'Countries',
            'Currencies',
            'Modules',
            'Static Modules',
            'Module Properties',
            'Themes',
            'Categories',
            'Category Properties',
            'Site Properties'
        ];

        $tab = str_replace(' ', '', strtolower($tab));
        $toBeSelected = Str::singular($tab);

        $selectedData = $viewData['siteInfo']->$toBeSelected; //lazy load

        $data = [];
        $viewName = 'settings';
        $tabName = Str::plural($tab);
        switch ($tabName) {
            case 'countries':
                $data = ['label' => 'Countries', 'data' => Country::with('lang:country_id,name')->get(['id'])];
                break;

            case 'zones':
                $data = ['label' => 'Zones', 'data' => Zone::all(['id', 'name'])];
                break;

            case 'platforms':
                $data = ['label' => 'Platforms', 'data' => Platform::all(['id', 'name'])];
                break;

            case 'languages':
                $data = [
                    'label' => 'Languages',
                    'data' => Lang::all(['id', 'name']),
                ];
                break;

            case 'hooks':
                $data = ['label' => 'Hooks', 'data' => Hook::all(['id', 'name'])];
                break;

            case 'currencies':
                $data = ['label' => 'Currency', 'data' => Currency::all(['id', 'name'])];
                break;

            case 'modules':
                $viewName = 'copier';
                $selectedData = Module::withoutGlobalScopes()->where('site_id', '=', $siteInfo->id)->get();

                $message = ($selectedData->count() > 0) ? 'Below modules are already available in your site.' : 'You can copy module from desired site. Choose site option, select and click on Add Selected.';
                //Because we are shwoing site to choose
                $data = [
                    'label' => 'Modules',
                    'data' => ['allSites' => Site::with('lang')->get()],
                    'message' => $message,
                ];

                break;

            case 'staticmodules':
                $viewName = 'copier';
                $selectedData = StaticModuleContent::withoutGlobalScopes()->where('site_id', '=', $siteInfo->id)->get();

                $message = ($selectedData->count() > 0) ? 'Below static modules are already available in your site.' : 'You can copy static module from desired site. Choose site option, select and click on Add Selected.';
                //Because we are shwoing site to choose
                $data = [
                    'label' => 'StaticModules',
                    'data' => ['allSites' => Site::with('lang')->get()],
                    'message' => $message,
                ];

                break;

            case 'siteproperties':
                $viewName = 'copier';
                $selectedData = SiteProp::withoutGlobalScopes()->where('site_id', '=', $siteInfo->id)->get();
                $message = ($selectedData->count() > 0) ? 'Below properties are already available in your site.' : 'You can copy properties from desired site. Choose site option, select and click on Add Selected.';
                //Because we are shwoing site to choose
                $data = [
                    'label' => 'SiteProperties',
                    'data' => ['allSites' => Site::with('lang')->get()],
                    'message' => $message,
                ];

                break;
            case 'moduleproperties':
                $viewName = 'copier';
                $selectedData = ModuleProp::withoutGlobalScopes()->with([
                    'module' => function ($query) {
                        $query->withoutGlobalScopes()->select('id', 'alias');
                    }
                ])->where('site_id', '=', $siteInfo->id)->orderBy('module_id')->get();
                $message = ($selectedData->count() > 0) ? 'Below properties are already available in your site.' : 'You can copy properties from desired site. Choose site option, select and click on Add Selected.';
                //Because we are shwoing site to choose
                $data = [
                    'label' => 'ModuleProperties',
                    'data' => ['allSites' => Site::with('lang')->get()],
                    'message' => $message,
                ];

                break;

            case 'themes':
                $viewName = 'copier';
                $selectedData = Theme::withoutGlobalScopes()->where('site_id', '=', $siteInfo->id)->get();
                $message = ($selectedData->count() > 0) ? 'Below themes are already available in your site.' : 'You can copy theme from desired site. Choose site option, select and click on Add Selected.';
                //Because we are shwoing site to choose
                $data = [
                    'label' => 'Themes',
                    'data' => ['allSites' => Site::with('lang')->get()],
                    'message' => $message,
                ];

                break;

            case 'categories':
                $viewName = 'copier';
                $selectedData = Category::withoutGlobalScopes()->with('lang')->where('site_id', '=', $siteInfo->id)->get();

                $path = htcms_admin_path('category/settings');
                $message = ($selectedData->count() > 0) ? 'Below categories are already available in your site.' : 'You can copy categories from desired site. Choose site option, select and click on Add Selected.';
                //Because we are shwoing site to choose
                $data = [
                    'label' => 'Categories',
                    'data' => ['allSites' => Site::with('lang')->get()],
                    'message' => $message
                ];
                break;

            case 'categoryproperties':
                $viewName = 'copier';
                $selectedData = $this->categoryProperties($id);
                $message = ($selectedData->count() > 0) ? 'Below properties are already available in your site.' : 'You can copy properties from desired site. Choose site option, select and click on Add Selected.';
                //Because we are shwoing site to choose
                $data = [
                    'label' => 'CategoryProperties',
                    'data' => ['allSites' => Site::with('lang')->get()],
                    'message' => $message,
                ];
                break;

        }

        $viewData['selectedData'] = $selectedData;
        $viewData['activeTab'] = Str::plural(strtolower($tab));

        $viewData['allData'] = $data;
        $viewData['backURL'] = $this->getBackURL();

        return $this->viewNow('site.' . $viewName, $viewData);
    }

    /**
     * Save settings in current site. If you have pivot table
     * Find relationa and attach and detach from the site
     *
     * @return mixed
     */
    #[ChangesData]
    public function saveSettings($byPrams = null)
    {
        if (!$this->checkPolicy('edit')) {
            if (\request()->ajax()) {
                return response()->json(Message::getWriteError(), 401);
            } else {
                return htcms_admin_view('common.error', Message::getWriteError());
            }
        }

        $data = ($byPrams == null) ? request()->all() : $byPrams;
        $site_id = $data['site_id'] ?? null;
        // "platform" and "platforms" both work (the Settings page and API callers have sent either).
        $key = \Illuminate\Support\Str::plural(strtolower(trim((string) ($data['key'] ?? ''))));
        $ids = $data['ids'] ?? [];
        $action = (string) ($data['action'] ?? '');
        // The site's many-to-many settings the Settings page manages.
        $keys = ['platforms', 'hooks', 'languages', 'zones', 'countries', 'currencies'];
        if (empty($site_id) || ! in_array($key, $keys, true) || ! is_array($ids) || ! in_array($action, ['add', 'remove'], true)) {
            return response()->json(['status' => 422,
                'message' => 'site_id, ids, action (add or remove) and key (' . implode(', ', $keys) . ') are required.'], 422);
        }
        if ($denied = $this->siteAccessDenied($site_id)) {
            return $denied;
        }

        $site = Site::find($site_id);
        if ($site === null) {
            return response()->json(['status' => 404, 'message' => 'Site not found.'], 404);
        }

        if ($action === 'add') {
            $site->attachThings($key, $ids);

            return ['isSaved' => 1, 'ids' => $ids];
        }
        $site->detachThings($key, $ids);

        // Clear cache
        Site::clearConfigCache($site_id);

        return ['isSaved' => 1, 'ids' => $ids];
    }

    /**
     * Check if module is exist
     *
     * @param  array  $data
     * @param  string  $compare
     *                           $param string $compareKey - row key
     * @return bool
     */
    private function isExist($data = [], $compare = '', $compareKey = '', $identifier = '')
    {
        //if array -> comare = (value1, value2); //comparreKey = (key1, key2);
        //else -> comare = value1; //comparreKey = key1;
        foreach ($data as $key => $val) {
            if (is_array($compareKey)) {
                $valArr = [];
                foreach ($compareKey as $cKey) {
                    $valArr[] = $val[$cKey];
                }
                //check with compare keys and values
                if ($valArr === $compare) {
                    return true;
                }
            } else {
                if ($compare === $val[$compareKey]) {
                    return true;
                }
            }

        }

        return false;
    }

    /**
     * Remove settings. such as modules, categories, themes etc
     *
     * @return mixed
     */
    #[ChangesData]
    public function removeSettings()
    {
        if (!$this->checkPolicy('edit')) {
            if (\request()->ajax()) {
                return response()->json(Message::getWriteError(), 401);
            } else {
                return htcms_admin_view('common.error', Message::getWriteError());
            }
        }
        $data = request()->all();

        $site_id = $data['site_id'] ?? null;
        $ids = $data['ids'] ?? [];
        $removeWhat = (string) ($data['type'] ?? '');
        if (empty($site_id) || $removeWhat === '' || ! is_array($ids)) {
            return response()->json(['status' => 422, 'message' => 'site_id, ids and type are required.'], 422);
        }
        if ($denied = $this->siteAccessDenied($site_id)) {
            return $denied;
        }
        if (strtolower($removeWhat) === 'categoryproperties') {
            return $this->removeCategoryProperties((int) $site_id, $ids);
        }
        //To make it more readable - let use switch.

        $withData = [];
        switch (strtolower($removeWhat)) {
            case 'modules':
                $source = Module::class;
                break;
            case 'categories':
                $withData = ['lang'];
                $source = Category::class;
                break;
            case 'staticmodules':
                $source = StaticModuleContent::class;
                break;
            case 'siteproperties':
                $source = SiteProp::class;
                break;
            case 'moduleproperties':
                $source = ModuleProp::class;
                $withData = [
                    'module' => function ($query) {
                        $query->withoutGlobalScopes()->select('id', 'alias');
                    }
                ];
                break;
            case 'themes':
                $source = Theme::class;
                break;
        }

        if (! isset($source)) {
            return response()->json(['status' => 422, 'message' => 'Unknown type: ' . $removeWhat], 422);
        }

        // Only this site's records, and never the ones the site cannot run without: its default category and
        // theme, and the system site properties (site_installed). The browser asks before it sends this.
        $site = Site::withoutGlobalScopes()->find($site_id);
        $protected = [];
        if ($source === Category::class && $site) {
            $protected = array_filter([(int) $site->category_id]);
        } elseif ($source === Theme::class && $site) {
            $protected = array_filter([(int) $site->theme_id]);
        }

        $deleted = [];
        $skipped = [];
        $rows = $source::withoutGlobalScopes()->whereIn('id', (array) $ids)->where('site_id', '=', $site_id)->get();
        // One transaction: a failure part way leaves nothing half removed.
        try {
            DB::transaction(function () use ($rows, $protected, $source, &$deleted, &$skipped) {
                foreach ($rows as $row) {
                    $isSystem = $row instanceof SiteProp && $row->isSystem();
                    if ($isSystem || in_array((int) $row->id, $protected, true)) {
                        $skipped[] = ['id' => $row->id, 'reason' => $isSystem
                            ? 'Used by HashtagCMS itself.'
                            : 'It is the site\'s default ' . ($source === Theme::class ? 'theme' : 'category') . '.'];
                        continue;
                    }
                    if (($required = RequiredRecords::deleteDenied($row)) !== null) {
                        $skipped[] = ['id' => $row->id, 'reason' => $required];
                        continue;
                    }
                    if ($row->forceDelete()) {
                        $deleted[] = $row;
                    }
                }
            });
        } catch (\Throwable $e) {
            info('removeSettings failed: ' . $e->getMessage());

            return response()->json(['status' => 500, 'message' => 'Nothing was removed: ' . $e->getMessage()], 500);
        }
        $rData['deleted'] = $deleted;
        $rData['skipped'] = $skipped;
        // Fresh list: only the site scope is lifted, so soft-deleted rows stay hidden.
        $rData['siteData'] = $source::with($withData)->withoutGlobalScope(SiteScope::class)->where('site_id', '=', $site_id)->get();

        // Clear cache
        Site::clearConfigCache($site_id);

        return $rData;

    }

    private function saveSettingWithLangs($data, $source, $langSource, $idField = null, $tabs = null, $toSite = null)
    {
        $inserted = false;
        $insertedModels = [];
        $toSiteId = $toSite['site_id'];
        $idField = ($idField === null) ? '' : $idField;
        $data = ($data === null) ? [] : $data;

        DB::beginTransaction();

        foreach ($data as $key => $val) {

            $oldId = $val['id'];

            //get all languages for a category
            $langData = $langSource::withoutGlobalScopes()->where($idField, '=', $oldId)->get()->toArray();

            unset($val['id']);
            unset($val['lang']); //if exists

            $content = new $source;
            foreach ($val as $k => $v) {
                if ($tabs === 'moduleproperties') {
                    // We already mapped this in copySettings for moduleproperties
                    if ($k === 'module') {
                        continue;
                    }
                }
                $content->$k = $v;
            }

            if ($content->save()) {
                $inserted = true;
                $insertedModels[] = $content;
            }

            //Need to copy category_sites
            if ($tabs === 'categories') {
                $siteData = CategorySite::where('category_id', '=', $oldId)->get()->toArray();
                $sData = [];
                foreach ($siteData as $s => $sd) {
                    $sd['category_id'] = $content->id;
                    $sd['site_id'] = $content->site_id;
                    $sd['theme_id'] = Theme::getThemeIdThroughSite((int) $sd['theme_id'], (int) $val['site_id']); //it already has withoutGlobalScopes()
                    $sd['created_at'] = htcms_get_current_date();
                    $sd['updated_at'] = htcms_get_current_date();

                    //if that category has theme and it is available in category_site table.
                    if ($sd['theme_id']) {
                        $sData[] = $sd;
                    }

                }
                try {
                    $inserted = CategorySite::insert($sData);
                } catch (\Exception $e) {
                    DB::rollBack();
                    $inserted = false;
                    return ['success' => false, 'models' => []];
                }
            }

            foreach ($langData as $lKey => $lVal) {
                $lVal[$idField] = $content->id;
                $lVal['created_at'] = htcms_get_current_date();
                $lVal['updated_at'] = htcms_get_current_date();

                try {
                    $content->lang()->create($lVal);
                    $inserted = true; // a flag, not the model: callers report it as success (CloneSiteJob needs a bool)
                } catch (\Exception $e) {
                    DB::rollBack();
                    $inserted = false;
                    return ['success' => false, 'models' => []];
                }
            }
        }
        DB::commit();

        return ['success' => $inserted, 'models' => $insertedModels];
    }

    /**
     * Copy things from source site to target site
     *
     * @return array
     */
    #[ChangesData]
    public function copySettings($byPrams = null)
    {

        if (!$this->checkPolicy('edit')) {
            if (\request()->ajax()) {
                return response()->json(Message::getWriteError(), 401);
            } else {
                return htcms_admin_view('common.error', Message::getWriteError());
            }
        }

        $data = ($byPrams == null) ? request()->all() : $byPrams;
        $fromSite = $data['fromSite'];
        $toSite = $data['toSite'];
        $copyWhat = $data['type'];
        $toSite_id = $toSite['site_id'];
        if ($denied = $this->siteAccessDenied(...array_filter([$fromSite['site_id'] ?? null, $toSite_id], fn ($id) => $id !== null))) {
            return $denied;
        }

        if (strtolower($copyWhat) === 'categoryproperties') {
            return $this->copyCategoryProperties($fromSite, (int) $toSite_id);
        }

        $resetId = true;
        $compareKey = 'alias';
        $withData = [];
        switch (strtolower($copyWhat)) {
            case 'modules':
                $source = Module::class;
                break;

            case 'staticmodules':
                $source = StaticModuleContent::class;
                $resetId = true;
                break;

            case 'siteproperties':
                $compareKey = ['name', 'platform_id'];
                $source = SiteProp::class;
                break;

            case 'themes':
                $source = Theme::class;
                break;

            case 'categories':
                $compareKey = 'link_rewrite';
                $source = Category::class;
                $resetId = true;
                $withData = ['lang'];
                break;

            case 'moduleproperties':
                $compareKey = ['name', 'platform_id', 'module_id'];
                $source = ModuleProp::class;
                $resetId = true;
                $withData = [
                    'module' => function ($query) {
                        $query->withoutGlobalScopes()->select('id', 'alias');
                    }
                ];
                break;
            default:
                return ['error' => true, 'message' => "Don't know what to do."];
                break;
        }

        $existing = $source::where('site_id', '=', $toSite_id)->withoutGlobalScopes()->get(); //fetch existing

        $data = $fromSite['data'];

        // Pre-process for moduleproperties to resolve module_id before checking existence
        if ($copyWhat === 'moduleproperties') {
            $mappedData = [];
            foreach ($data as $val) {
                $sourceModuleId = $val['module_id'];
                $moduleAlias = DB::table('modules')->where('id', $sourceModuleId)->value('alias');
                if ($moduleAlias) {
                    $targetModuleId = DB::table('modules')->where('alias', $moduleAlias)->where('site_id', $toSite_id)->value('id');
                    if ($targetModuleId) {
                        $val['module_id'] = $targetModuleId;
                        $mappedData[] = $val;
                    }
                }
            }
            $data = $mappedData;
        }

        $toBeInserted = [];
        $alreadyExist = [];

        if (count($existing) > 0) {
            //filter
            foreach ($data as $key => $val) {
                if (is_array($compareKey)) {
                    $values = [];
                    foreach ($compareKey as $cKey) {
                        $values[] = $val[$cKey];
                    }
                } else {
                    $values = $val[$compareKey];
                }
                if ($this->isExist($existing, $values, $compareKey, $copyWhat) === false) {
                    $toBeInserted[] = $val;
                } else {
                    $alreadyExist[] = $val;
                }
            }

        } else {
            $toBeInserted = $data;
        }


        //remove some of keys and add site id
        $finalData = [];
        if (count($toBeInserted) > 0) {
            foreach ($toBeInserted as $key => $val) {
                $finalData[$key] = $val;
                $finalData[$key]['site_id'] = $toSite_id;

                unset($finalData[$key]['selected']);
                unset($finalData[$key]['created_at']);
                unset($finalData[$key]['updated_at']);
                unset($finalData[$key]['deleted_at']);

                $finalData[$key]['created_at'] = htcms_get_current_date();
                $finalData[$key]['updated_at'] = htcms_get_current_date();
            }
        }
        $inserted = false;
        $insertedModels = [];
        $msg = '';
        if (count($finalData) > 0) {
            DB::beginTransaction();
            try {
                switch (strtolower($copyWhat)) {
                    case 'modules':
                    case 'siteproperties':
                    case 'themes':
                        $activeModel = strtolower($copyWhat) === 'modules' ? Module::class : (strtolower($copyWhat) === 'themes' ? Theme::class : SiteProp::class);
                        foreach ($finalData as $row) {
                            $m = new $activeModel();
                            if ($resetId === true) {
                                unset($row['id']);
                            }
                            $m->fill($row);
                            if ($m->save()) {
                                $inserted = true;
                                $insertedModels[] = $m;
                            }
                        }
                        break;

                    case 'staticmodules':
                        $res = $this->saveSettingWithLangs($finalData, StaticModuleContent::class, StaticModuleContentLang::class, 'static_module_content_id', 'staticmodules', $toSite);
                        $inserted = $res['success'];
                        $insertedModels = $res['models'];
                        break;

                    case 'categories':
                        $res = $this->saveSettingWithLangs($finalData, Category::class, CategoryLang::class, 'category_id', 'categories', $toSite);
                        $inserted = $res['success'];
                        $insertedModels = $res['models'];
                        break;

                    case 'moduleproperties':
                        $res = $this->saveSettingWithLangs($finalData, ModuleProp::class, ModulePropLang::class, 'module_prop_id', 'moduleproperties', $toSite);
                        $inserted = $res['success'];
                        $insertedModels = $res['models'];
                        break;
                }
            } catch (\Exception $e) {
                DB::rollBack();
                $msg = $e->getMessage() . ' @ ' . $e->getLine() . ' fileName: ' . $e->getFile();
                $inserted = false;
            }
            DB::commit();
        }

        $rData['siteData'] = $source::with($withData)->where('site_id', '=', $toSite_id)->withoutGlobalScopes()->get(); //get fresh one
        $rData['inserted'] = $inserted;
        $rData['copied'] = $insertedModels;
        $rData['ignored'] = $alreadyExist;
        $rData['message'] = $msg;

        // Clear cache if inserted
        if ($inserted) {
            Site::clearConfigCache($toSite_id);
        }

        return $rData;
    }

    /**
     * Which category of a site has which category property on which platform, as the Settings page lists it
     *
     * @param  int|string  $siteId
     * @return \Illuminate\Support\Collection<int, array{id: int, name: string}>
     */
    private function categoryProperties($siteId): \Illuminate\Support\Collection
    {
        return CategoryCategoryProp::withoutGlobalScope(SiteScope::class)
            ->with(['property', 'platform', 'category' => fn ($query) => $query->withoutGlobalScopes()->with('lang')])
            ->where('site_id', '=', $siteId)->orderBy('category_id')->orderBy('platform_id')->orderBy('id')->get()
            ->map(fn (CategoryCategoryProp $row) => ['id' => $row->id, 'name' => implode(' / ', [
                $row->category->lang->name ?? $row->category->link_rewrite ?? 'Deleted category',
                $row->platform->name ?? '-',
                $row->property === null ? 'Deleted property' : $row->property->name.' = '.Str::limit($row->property->value, 60),
            ])])->toBase();
    }

    /**
     * Take category properties from the categories of one site. The properties themselves stay.
     *
     * @param  array<int|string>  $ids
     * @return array<string, mixed>
     */
    private function removeCategoryProperties(int $siteId, array $ids): array
    {
        $rows = CategoryCategoryProp::withoutGlobalScope(SiteScope::class)->where('site_id', $siteId)->whereIn('id', $ids)->get();
        DB::transaction(fn () => $rows->each->delete());
        Site::clearConfigCache($siteId);

        return ['deleted' => $rows->modelKeys(), 'skipped' => [], 'siteData' => $this->categoryProperties($siteId)];
    }

    /**
     * All sites share the category properties: copying gives them to the same categories (by link_rewrite) of the site.
     *
     * @param  array<string, mixed>  $fromSite
     * @return array<string, mixed>
     */
    private function copyCategoryProperties(array $fromSite, int $toSiteId): array
    {
        $ids = array_map('intval', array_column($fromSite['data'] ?? [], 'id'));
        $result = (new CategoryPropertyCopier())->copyAssignments((int) ($fromSite['site_id'] ?? 0), $toSiteId, $ids);
        $inserted = $result['copied'] !== [];
        if ($inserted) {
            Site::clearConfigCache($toSiteId);
        }

        return $result + [
            'siteData' => $this->categoryProperties($toSiteId),
            'inserted' => $inserted,
            'message'  => $inserted ? '' : 'Nothing was copied. This site has no such category, or the category already has a property with that name on the platform.',
        ];
    }

    /**
     * Get all sites
     *
     * @return Site[]|\Illuminate\Database\Eloquent\Collection
     */
    public function getAllSite()
    {
        return Site::getSupportedSitesForUser(Auth::user()->id);
    }

    /**
     * Get all sites
     *
     * @return Site[]|\Illuminate\Database\Eloquent\Collection
     */
    public function allsites()
    {
        return Site::getSupportedSitesForUser(Auth::user()->id);
    }

    /**
     * Get all sites for user
     *
     * @return Site[]|\Illuminate\Database\Eloquent\Collection
     */
    public function getSitesForUsers()
    {

        $allSites = Site::getSupportedSitesForUser(Auth::user()->id);


        return $allSites;
    }

    /**
     * Get tabs data by site
     *
     * @param  null  $site_id
     * @return array
     */
    public function getBySite($site_id = null, $key = 'modules')
    {

        if ($site_id != null) {
            if (!$this->checkPolicy('read')) {
                return response()->json(Message::getReadError(), 403);
            }
            if ($denied = $this->siteAccessDenied($site_id)) {
                return $denied;
            }
            $data = [];
            switch (strtolower($key)) {
                case 'modules':
                    $data = Module::withoutGlobalScopes()->where('site_id', '=', $site_id)->get();
                    break;

                case 'staticmodules':
                    $data = StaticModuleContent::withoutGlobalScopes()->where('site_id', '=', $site_id)->get();
                    break;

                case 'siteproperties':
                    // Only the site scope is lifted: withoutGlobalScopes() would also bring back soft-deleted rows.
                    $data = SiteProp::withoutGlobalScope(SiteScope::class)->where('site_id', '=', $site_id)->get();
                    break;

                case 'themes':
                    $data = Theme::withoutGlobalScopes()->where('site_id', '=', $site_id)->get();
                    break;

                case 'categories':
                    $data = Category::withoutGlobalScopes()->with('lang')->where('site_id', '=', $site_id)->get();
                    break;

                case 'moduleproperties':
                    $data = ModuleProp::withoutGlobalScope(SiteScope::class)->with([
                        'module' => function ($query) {
                            $query->withoutGlobalScopes()->select('id', 'alias');
                        }
                    ])->where('site_id', '=', $site_id)->orderBy('module_id')->orderBy('platform_id')->get();
                    break;

                case 'categoryproperties':
                    $data = $this->categoryProperties($site_id);
                    break;
            }

            return $data;
        }

        return ['error' => true, 'message' => 'Site id is not provided'];
    }

    /**
     * @return mixed
     */
    public function copysite()
    {
        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }
        $viewData['siteInfo'] = Site::with('lang')->get();
        $viewData['backURL'] = $this->getBackURL();

        $viewData['runMode'] = \HashtagCms\Queue\RunMode::info();
        return $this->viewNow('site.site-clone', $viewData);
    }

    /**
     * Clone a site from source to target
     * 
     * @param int|null $source_site_id
     * @param int|null $target_site_id
     * @return \Illuminate\Http\JsonResponse|array
     */
    #[ChangesData]
    public function cloneSite($source_site_id = null, $target_site_id = null)
    {
        // Check authorization
        if (!$this->checkPolicy('edit')) {
            if (\request()->ajax()) {
                return response()->json(Message::getWriteError(), 401);
            }
            return htcms_admin_view('common.error', Message::getWriteError());
        }

        // Get site IDs from request if not provided
        if (empty($source_site_id)) {
            $data = request()->all();
            $source_site_id = $data['sourceSiteId'] ?? null;
            $target_site_id = $data['tagetSiteId'] ?? null;
        }
        // The Site Cloner screen calls this. The clone goes through cloneSiteAsync (checks, then the queue):
        // with a real queue (database, redis, ...) a worker does it and this answers at once; with
        // QUEUE_CONNECTION=sync it has run by the time cloneSiteAsync returns. Either way the answer is the
        // list of {success, message} rows the screen already shows.
        $started = $this->cloneSiteAsync($source_site_id, $target_site_id);
        if (!($started instanceof \Illuminate\Http\JsonResponse) || $started->getStatusCode() !== 202) {
            return $started; // access, validation or queue error, with its message
        }
        $info = $started->getData(true);
        $jobId = $info['job_id'];

        if (($info['dispatch_method'] ?? '') === 'queue') {
            return [[
                'success' => true,
                'component' => 'queue',
                'job_id' => $jobId,
                // The screen follows the job at polling_url and shows one bar per step.
                'polling_url' => $info['polling_url'] ?? null,
                'stages' => \HashtagCms\Services\SiteCloner\SiteClonerService::stages('queued', 0),
                'message' => "Copying in the background (job {$jobId}). You can leave this page; the copy goes on.",
            ]];
        }

        $status = \HashtagCms\Queue\SmartJobDispatcher::getJobStatus($jobId) ?? [];
        $reason = \HashtagCms\Queue\RunMode::resolve()['reason'];
        if (($status['status'] ?? '') === 'failed') {
            return response()->json([
                'status' => 500,
                'title' => 'Error',
                'message' => 'Failed to clone site: ' . ($status['error'] ?? 'unknown error'),
            ], 500);
        }

        $results = $status['results'] ?? [];
        if ($reason !== null && \HashtagCms\Queue\RunMode::chosen() !== \HashtagCms\Queue\RunMode::NOW) {
            array_unshift($results, ['success' => true, 'component' => 'queue', 'message' => $reason]);
        }

        return $results;
    }
}
