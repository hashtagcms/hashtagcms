<?php

namespace HashtagCms\Http\Controllers\Admin;

use HashtagCms\Core\Attributes\ChangesData;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Models\Category;
use HashtagCms\Models\CategorySite;
use HashtagCms\Models\Platform;
use HashtagCms\Models\Site;
use HashtagCms\Models\Theme;

class CategoryController extends BaseAdminController
{
    /** The category_site columns the category settings screen may change. Names go into the SQL, so nothing else is taken from the request. */
    public const CATEGORY_SITE_COLUMNS = ['theme_id', 'icon', 'icon_css', 'header_content', 'footer_content', 'exclude_in_listing', 'position', 'cache_category'];

    /** Keeps only the allowed keys whose values are scalars or null. */
    private static function onlyColumns(mixed $values, array $allowed): array
    {
        if (!is_array($values)) {
            return [];
        }
        $out = [];
        foreach ($allowed as $column) {
            if (array_key_exists($column, $values) && (is_scalar($values[$column]) || $values[$column] === null)) {
                $out[$column] = $values[$column];
            }
        }

        return $out;
    }

    protected $dataFields = ['id', 'lang.name as name', 'link_rewrite', 'publish_status', 'read_count', 'updated_at'];

    protected $dataSource = Category::class;

    protected $dataWith = ['lang'];


    protected $moreActionBarItems = [
        [
            'label' => 'Category Site Settings',
            'as' => 'icon',
            'icon_css' => 'fa fa-cogs',
            'action' => 'category/settings',
        ],
    ];

    protected $bindDataWithListing = ['platforms' => ['dataSource' => Site::class, 'method' => 'getSupportedPlatforms']];

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $bindDataWithAddEdit = [
        'themes' => ['dataSource' => Theme::class, 'method' => 'all'],
        'sites' => ['dataSource' => Site::class, 'method' => 'all'],
        'siteDefaults' => ['dataSource' => Site::class, 'method' => 'getDefaults'],
        'categories' => ['dataSource' => Category::class, 'method' => 'parentOnly'],
        'target_types' => ['dataSource' => Category::class, 'method' => 'getTargetType'],
        'relation_types' => ['dataSource' => Category::class, 'method' => 'getLinkRelationType'],
        'platforms' => ['dataSource' => Platform::class, 'method' => 'all'],
    ];

    /**
     * @Override
     *
     * @param  int  $id
     * @param  int  $platform_id
     * @return \Illuminate\Http\Response|void
     */
    public function edit($id = 0, $platform_id = 1)
    {

        return parent::edit($id, $platform_id);

    }

    /**
     * Save
     *
     * @return mixed
     */
    public function store(Request $request)
    {

        $module_name = $request->module_info->controller_name;

        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }

        $rules = [
            'parent_id' => 'nullable|numeric',
            'site_id' => 'required|numeric',
            'is_site_default' => 'nullable|integer',
            'is_root_category' => 'nullable|integer',
            'is_new' => 'nullable|integer',
            'theme_id' => 'nullable|numeric',
            'icon' => 'nullable|file',
            'icon_css' => 'nullable|max:255|string',
            'position' => 'nullable|numeric',
            'has_wap' => 'nullable|integer',
            'wap_url' => 'nullable|max:255|string',
            'link_rewrite' => [
                'required',
                'max:255',
                'string',
                Rule::unique('categories')->where(function ($query) use ($request) {
                    $query->where('site_id', $request->input('site_id'))
                        ->whereNull('deleted_at');
                })->ignore($request->input('id', 0), 'id'),
            ],
            'controller_name' => 'nullable|max:255',
        ];

        $validator = Validator::make($request->all(), $rules);

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();


        $data = $request->all();

        $saveData['parent_id'] = $data['parent_id'];
        $saveData['site_id'] = $data['site_id'];
        $saveData['is_site_default'] = $data['is_site_default'] ?? 0;

        $saveData['is_root_category'] = $data['is_root_category'] ?? 0;

        if ($saveData['is_root_category'] == 1 && ($data['actionPerformed'] ?? '') == 'edit') {
            Category::where('id', '!=', $data['id'])
                ->where('site_id', $data['site_id'])
                ->update(['is_root_category' => 0]);
        }

        $saveData['is_new'] = $data['is_new'] ?? 0;
        $saveData['has_wap'] = $data['has_wap'] ?? 0;
        $saveData['wap_url'] = $data['wap_url'];
        $saveData['link_rewrite'] = $data['link_rewrite'];
        $saveData['link_rewrite_pattern'] = $data['link_rewrite_pattern'];
        $saveData['link_navigation'] = $data['link_navigation'];
        $saveData['has_some_special_module'] = $data['has_some_special_module'] ?? 0;
        $saveData['special_module_alias'] = $data['special_module_alias'];
        $saveData['insert_by'] = Auth::user()->id;
        $saveData['update_by'] = Auth::user()->id;
        $saveData['required_login'] = $data['required_login'] ?? 0;
        $saveData['publish_status'] = $data['publish_status'] ?? 0;
        $saveData['controller_name'] = $data['controller_name'] ?? null;
        $saveData['publish_at'] = $data['publish_at'] ?? null;
        $saveData['expire_at'] = $data['expire_at'] ?? null;

        //Language
        $langData['lang_id'] = $data['lang_id'] ?? htcms_get_language_id_for_admin();
        $langData['name'] = $data['lang_name'];
        $langData['title'] = $data['lang_title'];
        $langData['excerpt'] = $data['lang_excerpt'];
        $langData['content'] = $data['lang_content'];
        $langData['active_key'] = $data['lang_active_key'];
        $langData['third_party_mapping_key'] = $data['lang_third_party_mapping_key'];
        $langData['b2b_mapping'] = $data['lang_b2b_mapping'];
        $langData['is_external'] = $data['lang_is_external'] ?? 0;
        $langData['link_relation'] = $data['lang_link_relation'];
        $langData['target'] = $data['lang_target'];
        $langData['meta_title'] = $data['lang_meta_title'];
        $langData['meta_keywords'] = $data['lang_meta_keywords'];
        $langData['meta_description'] = $data['lang_meta_description'];
        $langData['meta_robots'] = $data['lang_meta_robots'];
        $langData['meta_canonical'] = $data['lang_meta_canonical'];

        //Site Data
        $siteData['site_id'] = $data['site_id'];
        $siteData['platform_id'] = $data['platform_id'];
        $siteData['exclude_in_listing'] = $data['exclude_in_listing'] ?? 0;

        $siteData['theme_id'] = $data['theme_id'];

        //update Image
        $icon = $this->upload($module_name, request()->file('icon'));

        //it will have some value if user has clicked on delete
        if ($data['icon_deleted'] != '0') {
            $siteData['icon'] = '';
        }

        if ($icon != null) {

            $siteData['icon'] = $icon;
        }


        $siteData['icon_css'] = $data['icon_css'];
        $siteData['header_content'] = $data['header_content'];
        $siteData['footer_content'] = $data['footer_content'];
        $siteData['exclude_in_listing'] = $data['exclude_in_listing'] ?? 0;

        //update date
        $saveData['updated_at'] = htcms_get_current_date();
        $langData['updated_at'] = htcms_get_current_date();
        $siteData['updated_at'] = htcms_get_current_date();

        if (($data['actionPerformed'] ?? '') !== 'edit') {
            //created at
            $saveData['created_at'] = htcms_get_current_date();
            $langData['created_at'] = htcms_get_current_date();
            $siteData['created_at'] = htcms_get_current_date();
        }

        //update position only if created
        if (($data['actionPerformed'] ?? '') !== 'edit') {
            $siteData['position'] = $this->dataSource::count() + 1;
        }

        $siteData['cache_category'] = $data['cache_category'];

        $arrSaveData = ['model' => $this->dataSource, 'data' => $saveData];
        $arrLangData = ['data' => $langData];
        $arrSiteData = ['data' => $siteData, 'site_id' => $siteData['site_id']];

        if (($data['actionPerformed'] ?? '') == 'edit') {

            $where = $data['id'];
            $saveData['update_by'] = Auth::user()->id;

            // On edit: target the specific platform that was selected
            $arrPlatformData = ['data' => $siteData, 'platform_id' => $siteData['platform_id']];

            $savedData = $this->saveDataWithLangAndSiteAndPlatform($arrSaveData, $arrLangData, $arrSiteData, $arrPlatformData, $where);

        } else {

            // On insert: omit platform_id so performInsert() inserts a row
            // for ALL supported platforms of the site automatically
            $arrPlatformData = ['data' => $siteData];

            $savedData = $this->saveDataWithLangAndSiteAndPlatform($arrSaveData, $arrLangData, $arrSiteData, $arrPlatformData);

        }

        $siteCount = $this->dataSource::where('site_id', $data['site_id'])->count();
        if ($siteCount == 1 || $saveData['is_root_category'] == 1) {
            Site::where('id', '=', $data['site_id'])->update(['category_id' => $savedData['id']]);
        }

        $viewData['id'] = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL'] = $data['backURL'] ?? null;
        $viewData['isSaved'] = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }

    /**
     * Setting view
     *
     * @return mixed
     */
    public function settings()
    {

        if (!$this->checkPolicy('read')) {
            return htcms_admin_view('common.error', Message::getReadError());
        }

        $request = request()->all();
        $platform_id = $request['platform_id'] ?? 1;
        $site_id = $request['site_id'] ?? htcms_get_siteId_for_admin();
        $microsite_id = $request['microsite_id'] ?? 0;

        $sites = Site::with([
            'microsite:site_id,id,name',
            'platform:id,name',
            'theme:site_id,id,name',
            'category' => function ($query) {
                $query->select(
                    'categories.site_id',
                    'category_langs.category_id',
                    'category_langs.name'
                );
            },
        ])->find($site_id)->toArray();

        $categories = CategorySite::with('lang')->where([['site_id', '=', $site_id], ['platform_id', '=', $platform_id]])->orderBy('position', 'asc')->get();

        $viewData['microsite_id'] = $microsite_id;
        $viewData['platform_id'] = $platform_id;
        $viewData['sitePlatforms'] = $sites['platform'];
        $viewData['siteMicrosites'] = $sites['microsite'];
        $viewData['siteThemes'] = $sites['theme'];
        $viewData['siteCategories'] = $sites['category'];
        $viewData['categories'] = $categories;
        $viewData['userRights'] = $this->getUserRights();

        return htcms_admin_view('category.settings', $viewData);
    }

    /**
     * update theme etc
     *
     * @return mixed
     */
    #[ChangesData]
    public function updateThemeAndEtc()
    {
        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(), \request()->ajax());
        }
        $siteId = htcms_get_siteId_for_admin();
        $where = self::onlyColumns(request()->input('where', []), ['category_id', 'platform_id']);
        $where['site_id'] = $siteId;
        $data = self::onlyColumns(request()->input('data', []), self::CATEGORY_SITE_COLUMNS);
        if (empty($data) || !isset($where['category_id'])) {
            return response()->json(['isSaved' => 0, 'message' => 'Nothing to save'], 422);
        }
        $rData['isSaved'] = $this->rawUpdate('category_site', $data, $where);
        Site::clearConfigCache($siteId);

        return $rData;
    }

    /**
     * Insert category
     *
     * @return mixed
     */
    #[ChangesData]
    public function insertCategory()
    {

        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(), \request()->ajax());
        }

        // Only category_site's own columns are taken from the request, and only for a site the user manages.
        $data = self::onlyColumns(request()->input('data', []),
            array_merge(['category_id', 'site_id', 'platform_id'], self::CATEGORY_SITE_COLUMNS));
        $applicableForAllPlatforms = request()->input('applicableForAllPlatforms');
        if (!isset($data['category_id'], $data['site_id'])) {
            return response()->json(['isSaved' => 0, 'message' => 'category_id and site_id are required'], 422);
        }
        if ($denied = $this->siteAccessDenied($data['site_id'])) {
            return $denied;
        }
        $inserted = [];
        if ($applicableForAllPlatforms) {
            $site = Site::with('platform')->find($data['site_id']);
            //loop
            $allPlatform = $site->platform;
            foreach ($allPlatform as $platform) {
                try {
                    $d = $data;
                    $d['platform_id'] = $platform->id;
                    $inserted[] = ['isSaved' => $this->rawInsert('category_site', $d), 'platform_id' => $platform->id];

                } catch (\Exception $exception) {
                    $inserted[] = ['isSaved' => false, 'platform_id' => $platform->id, 'error' => $exception->getMessage()];
                }
            }
        } else {
            $inserted[] = ['isSaved' => $this->rawInsert('category_site', $data), 'platform_id' => $data['platform_id']];
        }

        return $inserted;
    }

    /**
     * Delete a category
     *
     * @return mixed
     */
    #[ChangesData]
    public function deleteCategory()
    {
        if (!$this->checkPolicy('delete')) {
            return htcms_admin_view('common.error', Message::getDeleteError(), \request()->ajax());
        }
        // Never a delete from whatever the request sends: an empty where would remove every site's rows.
        $where = self::onlyColumns(request()->input('where', []), ['category_id', 'site_id', 'platform_id']);
        if (isset($where['category_id']) && !isset($where['site_id'])) {
            // The category settings screen sends no site: a category belongs to one site, so use that one.
            $where['site_id'] = Category::withoutGlobalScopes()->where('id', $where['category_id'])->value('site_id');
        }
        if (!isset($where['category_id'], $where['site_id'])) {
            return response()->json(['isSaved' => 0, 'message' => 'category_id and site_id are required'], 422);
        }
        if ($denied = $this->siteAccessDenied($where['site_id'])) {
            return $denied;
        }

        $rData['isSaved'] = $this->rawDelete('category_site', $where);

        return $rData;
    }

    /**
     * Update Index
     *
     * @return mixed
     */
    public function updateIndex()
    {
        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(), \request()->ajax());
        }

        $siteId = htcms_get_siteId_for_admin();

        // Build normalised items: each has a composite WHERE (category_id + platform_id + site_id) and only a position.
        // Column names go into the SQL, so only these are taken from the request; the site is always the admin's own.
        $items = [];
        foreach ((array) request()->input('data', []) as $value) {
            $where = self::onlyColumns($value['where'] ?? [], ['category_id', 'platform_id']);
            $data = self::onlyColumns($value['data'] ?? [], ['position']);
            if (!isset($where['category_id'], $where['platform_id'], $data['position'])) {
                continue;
            }
            $items[] = ['where' => $where + ['site_id' => $siteId], 'data' => $data];
        }

        try {
            $affected = $this->bulkRawUpdate('category_site', $items);
            Site::clearConfigCache($siteId);
        } catch (\Exception $exception) {
            return ['error' => true, 'message' => $exception->getMessage()];
        }

        $this->fireSorted(request()->input('data', request()->all()));
        return ['isSaved' => $affected];
    }

    /**
     * Update theme for all categories
     *
     * @return array|mixed
     */
    #[ChangesData]
    public function updateThemeForAllCategories()
    {
        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(), \request()->ajax());
        }
        $siteId = htcms_get_siteId_for_admin();
        $data = self::onlyColumns(request()->input('data', []), ['theme_id']);
        $where = self::onlyColumns(request()->input('where', []), ['platform_id']);
        $where['site_id'] = $siteId;
        if (empty($data)) {
            return response()->json(['error' => true, 'message' => 'Nothing to save'], 422);
        }
        try {
            DB::beginTransaction();
            $updated = $this->rawUpdate('category_site', $data, $where);
            Site::clearConfigCache($siteId);
        } catch (\Exception $exception) {
            DB::rollBack();

            return ['error' => true, 'message' => $exception->getMessage()];
        }
        DB::commit();

        return ['data' => $data, 'where' => $where, 'updated' => $updated];
    }
}
