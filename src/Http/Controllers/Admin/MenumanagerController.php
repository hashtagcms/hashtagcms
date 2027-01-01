<?php

namespace HashtagCms\Http\Controllers\Admin;

use HashtagCms\Core\Helpers\Message;
use HashtagCms\Core\Main\MenuLoader;
use HashtagCms\Models\MenuManager;
use HashtagCms\Models\Site;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;

/**
 * Menu Manager: the menus of the website (header, footer or any other). Themes read them with htcms_get_menu().
 */
class MenumanagerController extends BaseAdminController
{
    protected $dataFields = ['id', 'lang.name as name', 'menu_group as menu', 'section.name as section', 'link_rewrite as path', 'position', 'publish_status', 'updated_at'];

    protected $dataSource = MenuManager::class;

    protected $dataWith = ['lang', 'section'];

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $moreActionBarItems = [
        ['label' => 'Sort', 'as' => 'icon', 'icon_css' => 'fa fa-sort', 'action' => 'menumanager/sort'],
    ];

    protected $bindDataWithAddEdit = [
        'platforms' => ['dataSource' => Site::class, 'method' => 'getSupportedPlatforms'],
        'menuTypes' => ['link', 'module'],
        'menuCategories' => ['dataSource' => MenuManager::class, 'method' => 'menuCategories'],
        'groups' => ['dataSource' => MenuManager::class, 'method' => 'groupsToChoose'],
        'sections' => ['dataSource' => MenuManager::class, 'method' => 'sections'],
    ];

    public function edit($id = 0, $param1 = 0)
    {
        if ((int) $id > 0) {
            MenuManager::findOrFail((int) $id); // of the current site only: getById() reads without the site scope
        }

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

        $data = $request->all();
        $item = ($data['actionPerformed'] ?? '') === 'edit' ? MenuManager::findOrFail((int) ($data['id'] ?? 0)) : null;
        $siteId = (int) htcms_get_siteId_for_admin();
        $parentId = $request->filled('parent_id') ? (int) $request->input('parent_id') : null;

        $isModule = $request->input('menu_type') === 'module';

        $validator = Validator::make($data, [
            'page' => ['nullable', 'string', 'max:255'],
            'menu_type' => ['nullable', Rule::in(['link', 'module'])],
            'module_alias' => [$isModule ? 'required_without:module_tag' : 'nullable', 'nullable', 'string', 'max:150'],
            'module_tag' => ['nullable', 'string', 'max:150'],
            'menu_category' => ['nullable', 'string', 'max:60'],
            'mobile_action' => ['nullable', 'string', 'max:5000'],
            'icons_css' => ['nullable', 'string', 'max:5000'],
            'icon' => ['nullable', 'file', 'mimes:jpg,jpeg,png'],
            'link_tag_image' => ['nullable', 'file', 'mimes:jpg,jpeg,png'],
            'target_version' => ['nullable', 'string', 'max:50'],
            'platform_id' => ['nullable', 'integer', Rule::exists('platform_site', 'platform_id')->where('site_id', $siteId)],
            'name' => ['required', 'string', 'max:255'],
            'menu_group' => [$parentId === null ? 'required' : 'nullable', 'string', 'max:60', 'regex:/^[A-Za-z0-9_-]+$/'],
            'parent_id' => ['nullable', 'integer', Rule::exists('menu_managers', 'id')->where('site_id', $siteId)->whereNull('parent_id')->whereNull('deleted_at')],
            'link_rewrite' => [$parentId === null || $isModule ? 'nullable' : 'required', 'string', 'max:255', 'regex:#^(https?://|/(?!/))#i'],
        ], [
            'menu_group.regex' => 'The menu name can only have letters, numbers, - and _ (for example: header).',
            'parent_id.exists' => 'Pick one of the sections in the list.',
            'module_alias.required_without' => 'A module item needs a module alias or a module tag.',
            'link_rewrite.required' => 'An item inside a section needs a path, like /blog.',
            'link_rewrite.regex' => 'Start the path with / (or https:// for another site).',
        ]);
        $validator->after(function ($validator) use ($item, $parentId) {
            if ($item === null || $parentId === null) {
                return;
            }
            if ($parentId === (int) $item->id) {
                $validator->errors()->add('parent_id', 'An item cannot be inside itself.');
            } elseif ($item->children()->exists()) {
                $validator->errors()->add('parent_id', 'This item still has items inside it. Move or delete them first.');
            }
        });

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        // An item inside a section is in the section's menu.
        $group = $parentId === null ? $data['menu_group'] : MenuManager::whereKey($parentId)->value('menu_group');
        $stays = $item !== null && $item->position !== null && $item->menu_group === $group && (int) $item->parent_id === (int) $parentId;
        $saveData = [
            'site_id' => $siteId,
            'menu_group' => $group,
            'parent_id' => $parentId,
            'link_rewrite' => $data['link_rewrite'] ?? null,
            // A new item, and one that moves to another menu or section, goes last. The sort page changes the order.
            'position' => $stays ? $item->position : $this->nextPosition($group, $parentId),
            'publish_status' => (int) ! empty($data['publish_status']),
            'menu_type' => $data['menu_type'] ?? 'link',
            'module_alias' => $data['module_alias'] ?? null,
            'module_tag' => $data['module_tag'] ?? null,
            'page' => $data['page'] ?? null,
            'menu_category' => $data['menu_category'] ?? null,
            'mobile_action' => $data['mobile_action'] ?? null,
            'icons_css' => $data['icons_css'] ?? null,
            'target_version' => $data['target_version'] ?? null,
            'platform_id' => $data['platform_id'] ?? null,
            'login_required' => (int) ! empty($data['login_required']),
            'updated_at' => htcms_get_current_date(),
        ];

        foreach (['icon', 'link_tag_image'] as $image) {
            if (($data[$image.'_deleted'] ?? '0') != '0') { // the form's delete icon
                $saveData[$image] = null;
            }
            $path = $this->upload('menumanager', $request->file($image));
            if (! empty($path)) {
                $saveData[$image] = $path;
            }
        }

        $savedData = DB::transaction(function () use ($saveData, $item, $data) {
            $langData = ['data' => ['name' => $data['name']]];
            if ($item === null) {
                $saveData += ['created_at' => htcms_get_current_date()];

                // Every language of the site starts with this name.
                return $this->saveDataWithLang(['model' => $this->dataSource, 'data' => $saveData], $langData);
            }

            // Adds the name when the item has none in this language yet; saveDataWithLang() only updates one.
            $item->translate((int) htcms_get_language_id_for_admin(), $data['name']);
            $savedData = $this->saveDataWithLang(['model' => $this->dataSource, 'data' => $saveData], $langData, $item->id);
            $item->children()->update(['menu_group' => $saveData['menu_group']]);

            return $savedData;
        });

        $viewData['id'] = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL'] = $data['backURL'] ?? null;
        $viewData['isSaved'] = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }

    /**
     * Sort one menu: the first one, or the one picked on the page
     *
     * @param  string|null  $group
     * @return mixed
     */
    public function sort($group = null)
    {
        if (! $this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(['backUrl' => $this->getBackURL()]));
        }

        $groups = MenuManager::groups();
        $group = in_array($group, $groups, true) ? $group : ($groups[0] ?? '');

        return htcms_admin_view('menumanager.sorting', [
            'backURL' => htcms_admin_path('menumanager'),
            'data' => MenuManager::tree($group, (int) htcms_get_siteId_for_admin(), (int) htcms_get_language_id_for_admin(), publishedOnly: false),
            'fields' => ['id' => 'id', 'label' => 'name'],
            'groups' => $groups,
            'groupName' => $group,
        ]);
    }

    /**
     * Save the order: data = [{id, position}, ...]
     *
     * @return array<string, mixed>|mixed
     */
    public function updateIndex()
    {
        if (! $this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(), \request()->ajax());
        }

        $rows = [];
        foreach ((array) request()->input('data', []) as $row) {
            if (is_array($row) && isset($row['id'])) {
                $rows[] = ['id' => (int) $row['id'], 'position' => (int) ($row['position'] ?? 0)];
            }
        }
        // Only items of the admin's current site (SiteScope), so ids of another site are ignored.
        $ownIds = MenuManager::whereIn('id', array_column($rows, 'id'))->pluck('id')->map(fn ($id) => (int) $id)->all();
        $rows = array_values(array_filter($rows, fn ($row) => in_array($row['id'], $ownIds, true)));

        try {
            $affected = $this->bulkUpdateIndex('menu_managers', $rows);
        } catch (\Exception $exception) {
            return ['isSaved' => false, 'error' => true, 'message' => $exception->getMessage()];
        }

        MenuLoader::clearCache((int) htcms_get_siteId_for_admin());
        $this->fireSorted($rows);

        return ['isSaved' => true, 'indexUpdated' => $affected, 'affected' => $affected];
    }

    /** After the last item of the same menu and section. */
    private function nextPosition(string $group, ?int $parentId): int
    {
        return (int) MenuManager::where('menu_group', $group)->where('parent_id', $parentId)->max('position') + 1;
    }
}
