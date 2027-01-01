<?php

namespace HashtagCms\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use HashtagCms\Core\Helpers\Message;
use HashtagCms\Models\Category;
use HashtagCms\Models\CategoryCategoryProp;
use HashtagCms\Models\CategoryProp;
use HashtagCms\Models\Platform;

class CategorypropertyController extends BaseAdminController
{
    protected $dataFields = ['id', 'name', 'value', 'description', 'updated_at'];

    protected $dataSource = CategoryProp::class;

    protected $dataWith = ['lang', 'assignments'];

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $bindDataWithAddEdit = [
        'categories' => ['dataSource' => Category::class, 'method' => 'combo'],
        'platforms' => ['dataSource' => Platform::class, 'method' => 'all', 'params' => ['id', 'name']],
        'translationLanguage' => ['dataSource' => CategoryProp::class, 'method' => 'translationLanguage'],
    ];

    public function edit($id = 0, $param1 = 0)
    {
        $this->bindDataWithAddEdit['otherSites'] = CategoryProp::find((int) $id)?->otherSites((int) htcms_get_siteId_for_admin()) ?? [];

        return parent::edit($id, $param1);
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
        $editId = $isEdit ? (int) ($data['id'] ?? 0) : 0;
        $siteId = (int) htcms_get_siteId_for_admin();

        if (! empty($data['convert_camelcase']) && is_string($data['name'] ?? null)) {
            $data['name'] = $this->toCamelCase($data['name']);
        }

        $validator = Validator::make($data, [
            'id'            => $isEdit ? ['required', Rule::exists('category_props', 'id')->whereNull('deleted_at')] : [],
            'name'          => ['required', 'string', 'max:255'],
            'value'         => ['nullable', 'string', 'max:300'],
            'description'   => ['nullable', 'string', 'max:255'],
            'lang_value'       => ['nullable', 'string', 'max:300'],
            'lang_description' => ['nullable', 'string', 'max:255'],
            'category_id'   => ['nullable', 'array', 'required_with:platform_id'],
            'category_id.*' => ['integer', Rule::exists('categories', 'id')->where('site_id', $siteId)],
            'platform_id'   => ['nullable', 'array', 'required_with:category_id'],
            'platform_id.*' => ['integer', Rule::exists('platforms', 'id')],
        ], [
            'name.required'             => 'The property key (name) cannot be blank.',
            'category_id.required_with' => 'Select the categories for the selected platforms.',
            'platform_id.required_with' => 'Select the platforms for the selected categories.',
        ]);

        $validator->after(function ($validator) use ($data, $siteId, $editId) {
            if ($validator->errors()->isEmpty() && $this->nameIsTaken($data, $siteId, $editId)) {
                $validator->errors()->add('name', "A property named \"{$data['name']}\" already exists for one of these categories on the same platform.");
            }
        });

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        $saveData = [
            'name'        => $data['name'],
            'value'       => $data['value'] ?? '',
            'description' => $data['description'] ?? '',
            'updated_at'  => htcms_get_current_date(),
        ];
        if (! $isEdit) {
            $saveData['created_at'] = htcms_get_current_date();
        }

        $savedData = DB::transaction(function () use ($saveData, $editId, $data, $siteId) {
            $savedData = $this->saveData(['model' => $this->dataSource, 'data' => $saveData], $editId);
            /** @var CategoryProp $prop */
            $prop = $savedData['source'];
            // The form has these fields only when the site has more than one language.
            if (array_key_exists('lang_value', $data)) {
                $prop->translate((int) htcms_get_language_id_for_admin(), $data['lang_value'], $data['lang_description'] ?? null);
            }
            $prop->assignTo($siteId, $data['category_id'] ?? [], $data['platform_id'] ?? []);

            return $savedData;
        });

        $viewData['id']       = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL']  = $data['backURL'] ?? null;
        $viewData['isSaved']  = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }

    /**
     * Does a category that gets this name already have another property with it on the same platform? What was already
     * so before this save is let through, so that older data can still be edited.
     */
    private function nameIsTaken(array $data, int $siteId, int $editId): bool
    {
        $prop = $editId > 0 ? CategoryProp::findOrFail($editId) : new CategoryProp();
        $pairs = $prop->assignmentChanges($siteId, $data['category_id'] ?? [], $data['platform_id'] ?? [])['add'];
        if ($editId > 0 && $prop->name !== $data['name']) {
            $kept = $prop->assignments()->whereIn('category_id', $data['category_id'] ?? [])
                ->whereIn('platform_id', $data['platform_id'] ?? [])->get(['category_id', 'platform_id']);
            $pairs = array_merge($pairs, $kept->toArray());
        }

        $taken = CategoryCategoryProp::where('category_prop_id', '!=', $editId)
            ->whereHas('property', fn ($query) => $query->where('name', $data['name']))
            ->get()->map(fn ($row) => $row->category_id.'-'.$row->platform_id)->all();

        return array_intersect(array_map(fn ($pair) => $pair['category_id'].'-'.$pair['platform_id'], $pairs), $taken) !== [];
    }

    /**
     * "my key", "my-key" and "My_Key" become "myKey"; a name already in camelCase stays as it is.
     */
    private function toCamelCase(string $value): string
    {
        $isCamelCase = preg_match('/[A-Z]/', $value) && preg_match('/[a-z]/', $value) && ! preg_match('/[\s\-_]/', $value);

        return $isCamelCase ? lcfirst($value) : Str::camel(Str::lower($value));
    }
}
