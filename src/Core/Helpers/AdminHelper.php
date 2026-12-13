<?php

/**
 * Load view - This is just for admin
 */
use Illuminate\Support\Str;
use HashtagCms\Core\Utils\CacheKeys;

if (! function_exists('htcms_admin_view')) {
    /**
     * Load View. Load a default view if view is not availble.
     *
     * @param  array  $data
     * @return mixed
     */
    function htcms_admin_view($name, $data = [], $isAjax = false)
    {

        if (is_array($name)) {
            $viewCandidates = [];
            foreach ($name as $arg) {
                $viewCandidates[] = htcms_admin_get_view_path($arg);
                $viewCandidates[] = ltrim($arg, '.');
            }
            $viewCandidates[] = htcms_admin_get_view_path('common.error');
            $name = array_values(array_unique($viewCandidates));

        } else {

            //this is default message if view is not available.
            if (! htcms_is_view_exist($name)) {
                $data['title'] = 'Whooops!';
                $data['message'] = 'View not found! '.htcms_admin_get_view_path($name);
            }
            $name = [htcms_admin_get_view_path($name), ltrim($name, '.'), htcms_admin_get_view_path('common.error')]; //if there is no view defined
        }

        // Standardize Back Link Case Sensitivity and provide default
        if (!isset($data['backUrl']) && !isset($data['backURL'])) {
            if (isset(request()->module_info->controller_name)) {
                $data['backUrl'] = htcms_admin_path(request()->module_info->controller_name);
            }
        }
        if (isset($data['backUrl']) && !isset($data['backURL'])) {
            $data['backURL'] = $data['backUrl'];
        } else if (isset($data['backURL']) && !isset($data['backUrl'])) {
            $data['backUrl'] = $data['backURL'] ?? null;
        }

        // A refusal (Message::get*Error) or any other error with a 4xx/5xx status answers with that status,
        // as JSON to an ajax call and as the error page otherwise (it was 400 for ajax and 200 for the page).
        $status = (int) ($data['status'] ?? 0);
        $isErrorStatus = $status >= 400 && $status <= 599;

        if ($isAjax) {
            return response()->json($data, $isErrorStatus ? $status : 400);
        }

        if ($isErrorStatus) {
            return response(view()->first($name, $data), $status);
        }

        return view()->first($name, $data);
    }

}

if (! function_exists('htcms_admin_asset')) {
    /**
     * Check if url is secure
     *
     * @return bool
     */
    function htcms_admin_asset($url = '')
    {
        $preFix = Str::contains($url, '?') ? '&' : '?';
        $path = htcms_admin_config('theme_assets');
        $appUrl = htcms_admin_config('app_url');

        return $appUrl.'/'.$path.'/'.$url.$preFix.'v='.htcms_admin_config('version');
    }
}

if (! function_exists('htcms_admin_get_view_path')) {
    /**
     * Get View path
     *
     * @return string
     */
    function htcms_admin_get_view_path($name)
    {
        //If it contains namespace '::' we should respect that.
        //We also need to handle the leading dot added by traits if a namespace is present.
        if (Str::contains($name, '::')) {
            return ltrim($name, '.');
        }

        $theme = htcms_admin_theme();

        return $theme.'.'.ltrim($name, '.');
    }

}

if (! function_exists('htcms_admin_config')) {
    /**
     * Get Admin Config
     *
     * @param  string|null  $key
     * @param  null  $notCmsInfoObj
     * @return mixed|string
     */
    function htcms_admin_config($key = null, $notCmsInfoObj = null)
    {

        if ($notCmsInfoObj == null) {
            return ($key == null) ? json_encode(config('hashtagcmsadmin.cmsInfo')) : config('hashtagcmsadmin.cmsInfo.'.$key);
        }

        return ($key == null) ? json_encode(config('hashtagcmsadmin')) : config('hashtagcmsadmin.'.$key);

    }

}

if (! function_exists('htcms_admin_theme')) {

    /**
     * Get current admin theme name
     *
     * @return mixed
     */
    function htcms_admin_theme($theme="modern")
    {
        return config('hashtagcmsadmin.cmsInfo.theme', $theme);
    }

}

if (! function_exists('htcms_admin_base_resource')) {
    /**
     * Get Admin resource path
     *
     * @return mixed
     */
    function htcms_admin_base_resource()
    {
        return config('hashtagcmsadmin.cmsInfo.resource_dir');
    }

}

if (! function_exists('htcms_admin_path')) {
    /**
     * Get Admin path
     *
     * @param  string  $name
     * @return mixed|string
     */
    function htcms_admin_path($name = '', $queryParams = [])
    {
        $params = '';
        if (count($queryParams) > 0) {
            $params = [];
            foreach ($queryParams as $key => $val) {
                $params[] = "$key=$val";
            }
            $params = '?'.implode('&', $params);
        }

        return ($name != '') ? htcms_admin_config('base_path').'/'.$name.$params : htcms_admin_config('base_path');

    }

}

if (! function_exists('htcms_is_view_exist')) {
    /**
     * Check if view is exisit in current theme
     *
     * @return bool
     */
    function htcms_is_view_exist($name)
    {

        //Handle leading dots
        $cleanName = ltrim($name, '.');

        if (Str::contains($name, '::')) {
            return view()->exists($cleanName);
        }

        $theme = config('hashtagcmsadmin.cmsInfo.theme');
        if (view()->exists($theme.'.'.$cleanName)) {
            return true;
        }
        

        return false;
    }

}

if (! function_exists('htcms_get_media')) {
    /**
     * @param  string  $file
     * @return string
     */
    function htcms_get_media($file = '')
    {
        if ($file != '' && $file != null) {
            $media_path = config('hashtagcmsadmin.cmsInfo.media_path');

            return $media_path.'/'.$file;
        }

        return '';
    }

}

if (! function_exists('htcms_set_language_id_for_admin')) {

    /**
     * Set language id in session
     */
    function htcms_set_language_id_for_admin($id)
    {
        // No session()->save() here: Laravel saves the session at the end of the request, and saving now also
        // ages the flash data, so a message flashed for this page (such as the password reset "status") was gone
        // before the page was drawn.
        session([CacheKeys::CMS_LANG_ID => $id]);

        return true;
    }
}

if (! function_exists('htcms_get_language_id_for_admin')) {

    /**
     * get current language id
     *
     * @return \Illuminate\Session\SessionManager|\Illuminate\Session\Store|mixed
     */
    function htcms_get_language_id_for_admin()
    {
        return session(CacheKeys::CMS_LANG_ID, 1);
    }

}

if (! function_exists('htcms_set_siteId_for_admin')) {

    /**
     * Set language id in session
     */
    function htcms_set_siteId_for_admin($id)
    {
        session()->put(CacheKeys::CMS_SITE_ID, $id);
        return true;
    }

}

if (! function_exists('htcms_get_siteId_for_admin')) {

    /**
     * Get current site id
     *
     * @return \Illuminate\Session\SessionManager|\Illuminate\Session\Store|mixed
     */
    function htcms_get_siteId_for_admin()
    {
        return session(CacheKeys::CMS_SITE_ID, 1);
    }

}

if (! function_exists('htcms_get_save_path')) {

    /**
     * Get store path for view form
     *
     * @return mixed|string
     */
    function htcms_get_save_path($module_name)
    {
        return htcms_admin_path($module_name).'/store';
    }

}

if (! function_exists('htcms_get_module_name')) {

    /**
     * Get store path for view form
     *
     * @param  $module_info|Object
     * @return mixed|string
     */
    function htcms_get_module_name($module_info)
    {
        if ($module_info == null) {
            return '';
        }

        return Str::singular($module_info->name);
    }

}

if (! function_exists('htcms_get_current_date')) {

    /**
     * Get current date for db insert.
     * Returns a Carbon instance which respects the app timezone (config('app.timezone'))
     * and is automatically cast to the correct datetime format by Laravel's DB layer.
     *
     * @return \Carbon\Carbon
     */
    function htcms_get_current_date(): \Carbon\Carbon
    {
        return \Carbon\Carbon::now();
    }
}

if(!function_exists('htcms_get_admin_theme')){
    /**
     * Get current admin theme
     */
    function htcms_get_admin_theme() {
        return config('hashtagcmsadmin.cmsInfo.theme');
    }
}

if (!function_exists('htcms_is_raw_source_content')) {

    /**
     * True when page content should be edited as raw source (rich WYSIWYG disabled),
     * because a WYSIWYG editor corrupts template tokens on save — smart-quoting strings,
     * <p>-wrapping, and re-escaping entities.
     *
     * This is deliberately LANGUAGE-AGNOSTIC: HashtagCMS delivers raw `pageContent` over
     * the API to whatever frontend the integrator builds, so content may target Blade/PHP
     * OR a non-PHP engine (JSP `<% %>` / EL `${}` / JSTL `<c:...>`, Twig `{% %}` / `{# #}`,
     * Handlebars/Vue `{{ }}`). Any of those must skip the rich editor.
     *
     * It is only a DEFAULT for the editor's raw-source toggle — the author can always
     * override it. It is NOT the signal for Blade compilation; that stays strictly
     * Blade/PHP-specific in htcms_is_dynamic_content() (FrontendHelper), so JSP/Twig
     * content is never accidentally run through Blade::render().
     */
    function htcms_is_raw_source_content(?string $content): bool
    {
        if ($content === null || $content === '') {
            return false;
        }

        // Blade/PHP (reuse the canonical Blade detector) …
        if (function_exists('htcms_is_dynamic_content') && htcms_is_dynamic_content($content)) {
            return true;
        }

        // … or non-PHP template markers: JSP scriptlets/EL, JSTL tags, Twig blocks/comments.
        return (bool) preg_match('/<%|%>|\$\{|#\{|\{%|\{#|<\/?c:/', $content);
    }
}
