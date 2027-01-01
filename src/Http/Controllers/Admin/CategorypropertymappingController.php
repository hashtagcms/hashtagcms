<?php

namespace HashtagCms\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use HashtagCms\Core\Attributes\ChangesData;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Models\Category;
use HashtagCms\Models\CategoryCategoryProp;
use HashtagCms\Models\CategoryProp;
use HashtagCms\Models\Platform;

/** Which categories of the current site have which category property, one row per category, property and platform. */
class CategorypropertymappingController extends BaseAdminController
{
    protected $dataFields = ['id', 'category.link_rewrite as category', 'property.name as property', 'property.value as value', 'platform.name as platform', 'updated_at'];

    protected $dataSource = CategoryCategoryProp::class;

    protected $dataWith = ['category', 'property', 'platform'];

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $moreActionBarItems = [
        [
            'label' => 'Map Properties',
            'as' => 'icon',
            'icon_css' => 'fa fa-cogs',
            'action' => 'categorypropertymapping/settings',
        ],
    ];

    protected $bindDataWithAddEdit = [
        'categories' => ['dataSource' => Category::class, 'method' => 'combo'],
        'properties' => ['dataSource' => CategoryProp::class, 'method' => 'all', 'params' => ['id', 'name', 'value']],
        'platforms' => ['dataSource' => Platform::class, 'method' => 'all', 'params' => ['id', 'name']],
    ];

    public function edit($id = 0, $param1 = 0)
    {
        // The form is loaded without the site filter: another site's mapping must not open here.
        if ($id > 0) {
            CategoryCategoryProp::findOrFail($id);
        }

        return parent::edit($id, $param1);
    }

    /**
     * A mapping always goes back to the list, on the page and search it was opened from. The page before it can also be
     * the property's form (Edit Property, then Back), and going back there would never end.
     */
    protected function getBackURL($isEdit = false, $id = 0): string
    {
        $list = htcms_admin_path('categorypropertymapping');
        if ($id == 0) {
            return $list;
        }
        if (in_array(rtrim(strtok(url()->previous(), '?'), '/'), [url($list), url($list.'/search')], true)) {
            session()->put('categorypropertymapping.list', parent::getBackURL($isEdit, $id));
        }

        return session('categorypropertymapping.list', $list);
    }

    /**
     * @return \Illuminate\Http\RedirectResponse|mixed
     */
    public function store(Request $request)
    {
        if (! $this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError());
        }

        $data   = $request->all();
        $isEdit = ($data['actionPerformed'] ?? '') === 'edit';
        $siteId = (int) htcms_get_siteId_for_admin();

        $validator = Validator::make($data, [
            'id'               => $isEdit ? ['required', Rule::exists('category_category_props', 'id')->where('site_id', $siteId)->whereNull('deleted_at')] : [],
            'category_id'      => ['required', 'integer', Rule::exists('categories', 'id')->where('site_id', $siteId)],
            'category_prop_id' => ['required', 'integer', Rule::exists('category_props', 'id')->whereNull('deleted_at')],
            'platform_id'      => ['required', 'integer', Rule::exists('platforms', 'id')],
        ], [
            'category_id.required'      => 'Select a category.',
            'category_prop_id.required' => 'Select a property. Add one in Category Properties first if there is none.',
            'platform_id.required'      => 'Select a platform.',
        ]);

        $editId = $isEdit ? (int) ($data['id'] ?? 0) : 0;
        $validator->after(function ($validator) use ($data, $editId) {
            if ($validator->errors()->isEmpty() && $this->nameIsTaken($data, $editId)) {
                $validator->errors()->add('category_prop_id', 'This category already has a property with this name on this platform.');
            }
        });

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        $saveData = [
            'category_id'      => (int) $data['category_id'],
            'category_prop_id' => (int) $data['category_prop_id'],
            'platform_id'      => (int) $data['platform_id'],
            'site_id'          => $siteId,
            'updated_at'       => htcms_get_current_date(),
        ];
        if (! $isEdit) {
            $saveData['created_at'] = htcms_get_current_date();
        }

        $savedData = $this->saveData(['model' => $this->dataSource, 'data' => $saveData], $editId);

        $viewData['id']       = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL']  = $data['backURL'] ?? null;
        $viewData['isSaved']  = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }

    /**
     * Like Site Settings: all properties on the left, the ones a category has on a platform on the right.
     *
     * @return mixed
     */
    public function settings($category_id = 0, $platform_id = 0)
    {
        if (! $this->checkPolicy('read')) {
            return htcms_admin_view('common.error', Message::getReadError());
        }

        $categories = Category::with('lang')->orderBy('id')->get(); // of the current site
        $platforms = Platform::orderBy('id')->get(['id', 'name']);
        $category = $category_id ? $categories->firstWhere('id', (int) $category_id) : $categories->first();
        $platform = $platform_id ? $platforms->firstWhere('id', (int) $platform_id) : $platforms->first();
        abort_if(($category === null && $category_id) || $platform === null, 404);

        $properties = CategoryProp::orderBy('name')->orderBy('id')->get();
        $attachedIds = $category === null ? collect() : CategoryCategoryProp::where('category_id', $category->id)
            ->where('platform_id', $platform->id)->pluck('category_prop_id')->unique();
        // A table from before may still map a deleted property: it is listed, so that it can be removed.
        $attached = CategoryProp::withTrashed()->whereIn('id', $attachedIds)->orderBy('name')->orderBy('id')->get();

        return htcms_admin_view('categorypropertymapping.settings', [
            'categories' => $categories,
            'platforms'  => $platforms,
            'category'   => $category,
            'platform'   => $platform,
            'allData'    => ['label' => 'Properties', 'data' => $properties->map($this->listItem(...))->values()],
            'attached'   => $attached->map($this->listItem(...))->values(),
            'backURL'    => htcms_admin_path('categorypropertymapping'),
        ]);
    }

    /**
     * Add properties to a category on a platform, or remove them. The key is "category id-platform id".
     *
     * @return \Illuminate\Http\JsonResponse
     */
    #[ChangesData]
    public function saveSettings(Request $request)
    {
        if (! $this->checkPolicy('edit')) {
            return response()->json(Message::getWriteError(), 401);
        }

        $key = $request->input('key');
        [$categoryId, $platformId] = array_pad(explode('-', is_string($key) ? $key : '', 2), 2, null);
        $data = ['category_id' => $categoryId, 'platform_id' => $platformId] + $request->only(['ids', 'action']);
        $isAdd = $request->input('action') === 'add';
        $siteId = (int) htcms_get_siteId_for_admin();

        Validator::make($data, [
            'action'      => ['required', Rule::in(['add', 'remove'])],
            // The admin may have switched to another site since this page was opened.
            'category_id' => ['required', 'integer', Rule::exists('categories', 'id')->where('site_id', $siteId)->whereNull('deleted_at')],
            'platform_id' => ['required', 'integer', Rule::exists('platforms', 'id')],
            'ids'         => ['required', 'array'],
            'ids.*'       => $isAdd ? ['integer', Rule::exists('category_props', 'id')->whereNull('deleted_at')] : ['integer'],
        ], [
            'category_id.exists' => 'This category is not on the current site. Reload the page.',
            'ids.*.exists'       => 'A selected property was deleted. Reload the page.',
        ])->validate();

        $ids = array_values(array_unique(array_map('intval', $data['ids'])));
        $rows = CategoryCategoryProp::where('category_id', $categoryId)->where('platform_id', $platformId);

        if (! $isAdd) {
            $rows->whereIn('category_prop_id', $ids)->delete();

            return response()->json(['isSaved' => 1, 'ids' => $ids]);
        }

        $attachedIds = $rows->pluck('category_prop_id')->map('intval')->all();
        $newIds = array_values(array_diff($ids, $attachedIds));
        $newNames = CategoryProp::whereIn('id', $newIds)->pluck('name');
        $taken = $newNames->intersect(CategoryProp::whereIn('id', $attachedIds)->pluck('name'))->merge($newNames->duplicates())->unique();
        if ($taken->isNotEmpty()) {
            return response()->json(['error' => true,
                'message' => 'Nothing was added. A category can have only one property with the same name on a platform: '.$taken->implode(', ')], 422);
        }

        DB::transaction(function () use ($newIds, $categoryId, $platformId, $siteId) {
            foreach ($newIds as $id) {
                CategoryCategoryProp::create(['category_id' => (int) $categoryId, 'category_prop_id' => $id,
                    'platform_id' => (int) $platformId, 'site_id' => $siteId]);
            }
        });

        return response()->json(['isSaved' => 1, 'ids' => $ids]);
    }

    /**
     * A property as the two lists show it. Two properties can have the same name with different values.
     *
     * @return array{id: int, name: string}
     */
    private function listItem(CategoryProp $prop): array
    {
        return ['id' => $prop->id, 'name' => $prop->name.' = '.Str::limit($prop->value, 60).($prop->trashed() ? ' (deleted)' : '')];
    }

    /**
     * Does the category already have a property with the selected one's name on the platform? A mapping saved as it was
     * is let through, so that older data with such a pair can still be opened and saved.
     */
    private function nameIsTaken(array $data, int $editId): bool
    {
        $selected = [(int) $data['category_id'], (int) $data['category_prop_id'], (int) $data['platform_id']];
        $current = CategoryCategoryProp::find($editId);
        if ($current !== null && $selected === [(int) $current->category_id, (int) $current->category_prop_id, (int) $current->platform_id]) {
            return false;
        }

        $name = CategoryProp::whereKey($data['category_prop_id'])->value('name');

        return CategoryCategoryProp::where('id', '!=', $editId)
            ->where('category_id', $data['category_id'])
            ->where('platform_id', $data['platform_id'])
            ->whereHas('property', fn ($query) => $query->where('name', $name))
            ->exists();
    }
}
