<?php

namespace HashtagCms\Http\Controllers\Admin;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use HashtagCms\Core\Attributes\ChangesData;
use HashtagCms\Core\Helpers\Message;

use HashtagCms\Models\Lang;
use HashtagCms\Models\Site;
use PHPUnit\Exception;

class LanguageController extends BaseAdminController
{
    protected $dataFields = ['id', 'name', 'iso_code', 'language_code', 'created_at', 'updated_at'];

    protected $dataSource = Lang::class;    

    protected $minResults = 1;

    protected $actionFields = ['edit', 'delete']; //This is last column of the row

    protected $moreActionBarItems = [
        [
            'label' => 'Translator',
            'as' => 'icon',
            'icon_css' => 'fa fa-language',
            'action' => 'language/translator'
        ]
    ];


    /**
     * @return \Illuminate\Http\RedirectResponse|mixed
     */
    public function store(Request $request)
    {

        if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(['backUrl' => $this->getBackURL()]));
        }

        $rules = [
            'name' => 'required|max:40|string',
            'iso_code' => 'required|max:2',
            'language_code' => 'required|max:5|string',
            'date_format_lite' => 'nullable|max:32|string',
            'date_format_full' => 'nullable|max:32|string',
            'is_rtl' => 'nullable|integer'
        ];

        $validator = Validator::make($request->all(), $rules);

        // Redirects back with the errors and input, or answers 422 JSON to a JSON request.
        $validator->validate();

        $data = $request->all();

        $saveData['name'] = $data['name'];
        $saveData['iso_code'] = $data['iso_code'];
        $saveData['language_code'] = $data['language_code'];
        $saveData['date_format_lite'] = $data['date_format_lite'];
        $saveData['date_format_full'] = $data['date_format_full'];
        $saveData['is_rtl'] = $data['is_rtl'] ?? 0;

        //date
        $saveData['updated_at'] = htcms_get_current_date();
        if (($data['actionPerformed'] ?? '') !== 'edit') {
            $saveData['created_at'] = htcms_get_current_date();
        }

        $arrSaveData = ['model' => $this->dataSource, 'data' => $saveData];

        if (($data['actionPerformed'] ?? '') == 'edit') {

            $where = $data['id'];
            //This is in base controller
            $savedData = $this->saveData($arrSaveData, $where);

        } else {
            //This is in base controller
            $savedData = $this->saveData($arrSaveData);

            //Add default language in all tables based on new id
            if ($savedData['id']) {
                try {
                    // Copy from the site's default language (the one the content is written in),
                    // else from the first language. Runs on the queue (ProcessLangCopy).
                    $sourceLangId = self::copySourceLangId(htcms_get_siteId_for_admin(), $savedData['id']);
                    if ($sourceLangId !== null) {
                        (new Lang())->copyLangData($sourceLangId, $savedData['id'], Lang::getOnlyLangTables(), true);
                    }
                } catch (\Exception $e) {
                    logger()->error("Error adding language to queue: " . $e->getMessage());
                }
            }

            //update language count in site table;
            try {
                Site::updateLangCount(htcms_get_siteId_for_admin());
            } catch (Exception $exception) {
                //
            }

        }

        $viewData['id'] = $savedData['id'];
        $viewData['saveData'] = $data;
        $viewData['backURL'] = $data['backURL'] ?? null;
        $viewData['isSaved'] = $savedData['isSaved'];

        return htcms_admin_view('common.saveinfo', $viewData);
    }

    /**
     * The language a new language's content is copied from: the site's default language when it exists,
     * otherwise the first language. Null when there is nothing else to copy from.
     */
    public static function copySourceLangId(mixed $siteId, mixed $newLangId): ?int
    {
        $langs = Lang::withoutGlobalScopes()->where('id', '!=', $newLangId);
        $siteLangId = $siteId ? \Illuminate\Support\Facades\DB::table('sites')->where('id', $siteId)->value('lang_id') : null;
        $id = ($siteLangId && (clone $langs)->where('id', $siteLangId)->exists())
            ? $siteLangId
            : (clone $langs)->orderBy('id')->value('id');

        return $id === null ? null : (int) $id;
    }

    /**
     * Translate UI
     *
     * @param  int  $id
     * @return mixed
     */
    public function translator($id = 0)
    {
         if (!$this->checkPolicy('edit')) {
            return htcms_admin_view('common.error', Message::getWriteError(['backUrl' => $this->getBackURL()]));
        }

        $viewData['sites'] = Site::all();
        $viewData['languages'] = Lang::all();
        $viewData['backUrl'] = $this->getBackURL();
        $viewData['langTables'] = Lang::getAllLangTables();
        $viewData['actionPerformed'] = 'translation';
        $viewData['runMode'] = \HashtagCms\Queue\RunMode::info();
        $viewData['id'] = $id;

        return $this->viewNow('language.translator', $viewData);
    }

    /**
     * Translate now
     *
     * @param  int|null  $fromLang
     * @param  int|null  $fromSite
     * @param  int|null  $toLang
     * @param  int|null  $toSite
     * @param  array  $tables
     * @return array
     */
    #[ChangesData]
    public function translateNow(Request $request)
    {
        if (!$this->checkPolicy('edit')) {
            return response()->json(Message::getWriteError(), 403);
        }

        $rules = [
            'sourceLang' => 'required|numeric',
            'targetLang' => 'required|numeric',
            'tables' => 'required',
        ];

        $validator = Validator::make($request->all(), $rules);

        if ($validator->fails()) {

            if ($request->ajax()) {
                $msg['errors'] = $validator->getMessageBag()->toArray();

                return response()->json($msg, 400);
            } else {
                return redirect()->back()
                    ->withErrors($validator)
                    ->withInput();
            }

        }

        $data = request()->all();


        $fromLang = $data['sourceLang'];
        $toLang = $data['targetLang'];
        $tables = $data['tables'];

        if (is_string($tables)) {
            $tables = explode(',', $tables);
        }
        // Only content tables (*_langs) are copied, never any other table named in the request.
        $tables = array_values(array_intersect(array_map('trim', (array) $tables), Lang::getOnlyLangTables()));
        if ($tables === []) {
            return response()->json(['errors' => ['tables' => ['Choose one or more language tables (*_langs).']]], 400);
        }


        $mgsArr = [];


        // Dispatch queue logic
        $lang = new Lang();
        $mgsArr = $lang->copyLangData($fromLang, $toLang, $tables, true);


        $data = ['isSaved' => 1, 'message' => $mgsArr];

        return $data;

    }
}
