<?php

namespace HashtagCms\Core\Main;

use Illuminate\Support\Str;
use HashtagCms\Core\Utils\InfoKeys;
use HashtagCms\Models\Module;
use HashtagCms\Models\ModuleProp;
use HashtagCms\Events\ModuleLoaded;
use HashtagCms\Core\Contracts\CustomModuleHandler;

/**
 * Class ModuleLoader
 *
 * @version 1.5
 */
class ModuleLoader
{
    private int $totalModules = 0;

    private mixed $common;

    private array $seoModuleInfo = [];

    private bool $foundSeoModule = false;

    private bool $loginRequired = false;

    private bool $contentFound = true;

    /** Unmarked custom handler classes already warned about in this process. */
    private static array $warnedHandlers = [];

    private array $sharedModuleData = [];

    public function __construct()
    {
        $this->common = app()->HashtagCms;
    }

    /**
     * Get header json
     *
     * @return array|mixed
     */
    private function getHeaderJson(mixed $module)
    {
        $moduleHeaderJson = $module->headers;
        $headerJson = [];
        if (!empty($moduleHeaderJson)) {
            try {
                $headerJson = json_decode($moduleHeaderJson, true);
                if (!empty($headerJson)) {
                    foreach ($headerJson as $key => $value) {
                        $headerJson[$key] = ($value === '') ? request()->headers->get($key) : $value;
                    }
                } else {
                    info('Unable to parse header json for the module name: ' . $module->name . ', alias: ' . $module->alias);
                    $headerJson = [];
                }
            } catch (\Exception $exception) {
                info('Invalid header json for the module name: ' . $module->name . ', alias: ' . $module->alias);
                $headerJson = [];
            }
        }

        return $headerJson;
    }

    /**
     * Get query module
     *
     * @param  Module  $module
     */
    public function getQueryModule(mixed $module): array
    {
        $query = $module->data_handler;
        $ml = new QueryModuleLoader($query, $this->queryConnection($module));

        return $ml->getResult();
    }

    /**
     * The database connection a Query or QueryService module runs on: the name typed in the module's
     * Description, when config/database.php declares a connection by that name. Anything else, a real
     * description included, runs on the default connection.
     */
    public function queryConnection(mixed $module): ?string
    {
        $name = trim((string) ($module->description ?? ''));
        if ($name === '' || !preg_match('/^[A-Za-z0-9_\-]+$/', $name)) {
            return null;
        }

        return is_array(config('database.connections.' . $name)) ? $name : null;
    }

    /**
     * Get service module
     */
    public function getServiceModule(mixed $module, array $withData = []): mixed
    {

        $serviceUrl = ($module->data_handler == '' || $module->data_handler == null) ? '' : $module->data_handler;
        $methodType = $module->method_type;
        $headerJson = $this->getHeaderJson($module);

        $service_params = $module->service_params; //make data
        if ($service_params) {
            parse_str($service_params, $arguments);
            $withData = array_merge($withData, $arguments);
        }

        $ml = new ServiceModuleLoader($serviceUrl, $methodType, $withData, $headerJson);

        return $ml->getResult();
    }

    /**
     * Get module from a service URL. It also parse all query params and send it the service url
     */
    public function getUrlServiceModule(mixed $module, array $withData = []): ?array
    {

        $serviceUrl = ($module->data_handler == '' || $module->data_handler == null) ? '' : $module->data_handler;
        $methodType = $module->method_type;
        $dataKeyMap = $module->data_key_map;
        $headerJson = $this->getHeaderJson($module);

        $service_params = $module->service_params; //make data
        if ($service_params) {
            parse_str($service_params, $arguments);
            $withData = array_merge($withData, $arguments);
        }

        $ml = new UrlServiceModuleLoader($serviceUrl, $methodType, $withData, $dataKeyMap, $headerJson);

        return $ml->getResult();
    }

    /**
     * Get query service module
     * if query as data: call service, execute query and return datas
     * else if query is as param: execute query, replace query with servie url param/value and call service and return data
     */
    public function getQueryServiceModule(mixed $module): ?array
    {
        $query = $module->query_statement;
        $serviceUrl = ($module->data_handler == '' || $module->data_handler == null) ? '' : $module->data_handler;
        $methodType = $module->method_type;
        $queryAs = $module->query_as;

        $ml = new QueryServiceModuleLoader($query, $serviceUrl, $queryAs, $methodType, $this->queryConnection($module));

        return $ml->getResult();
    }

    /**
     * Get Static Module
     * Fetch data from a content table
     */
    public function getStaticModule(mixed $module): ?array
    {
        return $this->getStaticModuleByAlias($module->data_handler);
    }

    /**
     * Get Static Module
     * Fetch data from a content table
     */
    public function getStaticModuleByAlias(string $alias): ?array
    {
        $ml = new StaticModuleLoader($alias);

        return $ml->getResult();
    }

    /**
     * get custom module
     */
    public function getCustomModule(mixed $module): ?array
    {
        $handler = (string) ($module->data_handler ?? '');
        $data = [];
        if (strpos($handler, '@') === false) {
            return $data;
        }
        try {
            [$class, $method] = explode('@', $handler, 2);
            if (!$this->isAllowedCustomHandler($class, $method)) {
                return $data;
            }
            $args = [];
            if ($module->service_params) {
                parse_str($module->service_params, $args);
            }
            $data = app($class)->{$method}($module, $args);
            $data = (is_array($data)) ? $data : json_decode(json_encode($data), true);
        } catch (\Exception $e) {
            logger()->error("ModuleLoader: Error executing custom module {$module->name}: " . $e->getMessage());
        }

        return $data;
    }

    /**
     * A Custom module's handler must be an existing class with a public, non-static, non-magic method.
     * With hashtagcms.custom_module_strict on, the class must also implement CustomModuleHandler.
     * Without it, an unmarked class still runs but a deprecation warning is logged once per class.
     */
    protected function isAllowedCustomHandler(string $class, string $method): bool
    {
        if (!class_exists($class)) {
            logger()->warning("ModuleLoader: Custom module handler class $class not found");
            return false;
        }
        if ($method === '' || str_starts_with($method, '__') || !method_exists($class, $method)) {
            logger()->warning("ModuleLoader: Custom module handler method $class@$method not found or not allowed");
            return false;
        }
        $reflection = new \ReflectionMethod($class, $method);
        if (!$reflection->isPublic() || $reflection->isStatic()) {
            logger()->warning("ModuleLoader: Custom module handler $class@$method must be a public, non-static method");
            return false;
        }
        if (is_subclass_of($class, CustomModuleHandler::class)) {
            return true;
        }
        if (config('hashtagcms.custom_module_strict', false)) {
            logger()->warning("ModuleLoader: Custom module handler $class is refused: it does not implement " . CustomModuleHandler::class);
            return false;
        }
        if (!isset(self::$warnedHandlers[$class])) {
            self::$warnedHandlers[$class] = true;
            logger()->warning("ModuleLoader: Custom module handler $class does not implement " . CustomModuleHandler::class
                . '. It still runs, but will be refused once hashtagcms.custom_module_strict is on (the default in a later release).');
        }
        return true;
    }

    public function getServiceLaterModule(mixed $module): ?array
    {
        return [];
    }

    /**
     * Handle unknown module
     * Need a class under app\Parser\ModuleParser
     * Need a method whatever module type is. for example if module type is MenuService,
     * you need to create a method called getMenuServiceModule(mixed $module) in ModuleParser Class
     */
    public function getUnknownModule(mixed $module): ?array
    {
        $dataType = $module->data_type;
        //url query params
        $queryParams = request()->all();

        $appNamespace = app()->getNamespace();
        try {
            // 1. Check Automatic Service Discovery (App\Services\{DataHandler})
            if (!empty($dataType)) {
                $className = $appNamespace . "Services\\" . $dataType;
                $data = [];
                if (class_exists($className)) {
                    $instance = app($className);
                    if (method_exists($instance, 'handle')) {
                        $instance->handle($module, $queryParams);
                        if (method_exists($instance, 'getResult')) {
                            $data = $instance->getResult();
                        }
                        return $data;
                    }
                }
            }

            // 2. Fallback to ModuleParser
            $moduleType = "get{$dataType}Module";
            $callableApp = $appNamespace . "Parser\ModuleParser";
            if (class_exists($callableApp) && method_exists($callableApp, $moduleType)) {
                $moduleParser = new $callableApp;
                return $moduleParser->{$moduleType}($module);
            }
        } catch (\Exception $e) {
            info("Error in calling: $dataType for module: {$module->alias}");
            return [];
        }

        return [];
    }

    /**
     * Manipulate module data
     * added in v1.4.2
     */
    private function manipulateModuleData($data, $module_obj): mixed
    {
        $dataType = $module_obj->data_type;
        // has Parser\ModuleDataModifier ?
        // has Parser\ModuleDataModifier->moduleName();
        //based on ModuleAlias; MODULE_HEADER will be header() or MODULE_TOP_BANNER will be topBanner()
        // has Parser\ModuleDataModifier->moduleType();
        $moduleNameFn = Str::camel(strtolower($module_obj->alias));
        $moduleTypeFn = Str::camel(strtolower($dataType));

        $appNamespace = app()->getNamespace();
        $callableModifierApp = $appNamespace . "Parser\ModuleDataModifier";
        if (class_exists($callableModifierApp) && method_exists($callableModifierApp, $moduleNameFn)) {
            $moduleModifier = new $callableModifierApp;
            $data = $moduleModifier->{$moduleNameFn}($data, $module_obj);
        } elseif (class_exists($callableModifierApp) && method_exists($callableModifierApp, $moduleTypeFn)) {
            $moduleModifier = new $callableModifierApp;
            $data = $moduleModifier->{$moduleTypeFn}($data, $module_obj);
        }

        return $data;
    }

    /**
     * Get Module Data
     * It handles all type of module
     */
    public function getModuleData($module_obj): array|string|null
    {
        $dataType = $module_obj->data_type;
        $dataHandler = ($module_obj->data_handler == '' || $module_obj->data_handler == null) ? '' : $module_obj->data_handler;
        $methodType = $module_obj->method_type;
        $is_seo_module = $module_obj->is_seo_module;
        $is_mandatory = $module_obj->is_mandatory;
        $is_shared = $module_obj->shared;

        $moduleType = "get{$dataType}Module";

        $data = match (strtolower($dataType)) {
            'query', 'service', 'urlservice', 'queryservice', 'static', 'custom', 'servicelater' => $this->{$moduleType}($module_obj),
            default => $this->getUnknownModule($module_obj),
        };

        //Added in v1.4.2
        $data = $this->manipulateModuleData($data, $module_obj);

        //Save seo info
        if ($is_seo_module == 1 && $this->foundSeoModule == false) {

            $forSeo = (array) json_decode(json_encode($data), true);
            $forSeo = (isset($forSeo[0]) && is_array($forSeo[0])) ? $forSeo[0] : $forSeo;

            if (count($forSeo) > 0) {
                $this->foundSeoModule = true;

                // Only the page's main (SEO) module says whether the page is members-only: its first row is the page
                // being shown. Other modules, such as a "latest posts" list, may hold members-only rows on a public page.
                if ((int) ($forSeo['required_login'] ?? 0) === 1) {
                    $this->loginRequired = true;
                }
                $active_key = (isset($forSeo['active_key']) && !empty($forSeo['active_key'])) ? $forSeo['active_key'] : null;
                $page_link_rewrite = (isset($forSeo['link_rewrite']) && !empty($forSeo['link_rewrite'])) ? $forSeo['link_rewrite'] : null;
                $meta_title = (isset($forSeo['meta_title']) && !empty($forSeo['meta_title'])) ? $forSeo['meta_title'] : null;
                $meta_keywords = (isset($forSeo['meta_keywords']) && !empty($forSeo['meta_keywords'])) ? $forSeo['meta_keywords'] : null;
                $meta_description = (isset($forSeo['meta_description']) && !empty($forSeo['meta_description'])) ? $forSeo['meta_description'] : null;
                $meta_robots = (isset($forSeo['meta_robots']) && !empty($forSeo['meta_robots'])) ? $forSeo['meta_robots'] : null;
                $meta_canonical = (isset($forSeo['meta_canonical']) && !empty($forSeo['meta_canonical'])) ? $forSeo['meta_canonical'] : null;

                $this->seoModuleInfo = [
                    'metaTitle' => $meta_title,
                    'metaKeywords' => $meta_keywords,
                    'metaDescription' => $meta_description,
                    'metaRobots' => $meta_robots,
                    'metaCanonical' => $meta_canonical,
                    'activeKey' => $active_key,
                    'link_rewrite' => $page_link_rewrite,
                    'page_id' => $forSeo['id'] ?? null,
                    'page_name' => $forSeo['name'] ?? null,
                ];

                if (isset($forSeo['header_content'])) {
                    $this->seoModuleInfo['headerContent'] = (isset($forSeo['header_content']) && !empty($forSeo['header_content'])) ? $forSeo['header_content'] : '';
                    $this->seoModuleInfo['footerContent'] = (isset($forSeo['footer_content']) && !empty($forSeo['footer_content'])) ? $forSeo['footer_content'] : '';
                }
            }
        }

        // Is there any module is required in a category?
        // let's check it -- && self::getMandatoryCheck()
        if (($is_mandatory == 1 && is_array($data) && count($data) === 0)) {
            $this->contentFound = false;
        }

        //increase module count
        $this->totalModules++;

        //Check if this is sharable
        if ($is_shared == 1) {
            $this->setSharedModuleData($module_obj->alias, $data);
        }

        try {
            //Dispatch Event
            ModuleLoaded::dispatch($module_obj, $data);
        } catch (\Exception $e) {
            info('ModuleLoaded Event Dispatch Error: ' . $e->getMessage());
        }

        return $data;
    }

    /**
     * Set shared module data
     */
    public function setSharedModuleData(string $alias, mixed $data): void
    {
        $infoLoader = app()->HashtagCms->infoLoader();
        $alias = $alias . '_' . $infoLoader->getContextVars(InfoKeys::SITE_ID);
        $this->sharedModuleData[$alias] = $data;
    }

    /**
     * Get shared module data
     */
    public function getSharedModuleData(string $alias): mixed
    {
        $infoLoader = app()->HashtagCms->infoLoader();
        $alias = $alias . '_' . $infoLoader->getContextVars(InfoKeys::SITE_ID);

        return (isset($this->sharedModuleData[$alias]) && !empty($this->sharedModuleData[$alias])) ? $this->sharedModuleData[$alias] : null;
    }

    /**
     * This is set when you call getModules();
     */
    public function getModulesCount(): int
    {
        return $this->totalModules;
    }

    /**
     * Get module info by alias
     */
    public function getModuleInfo(string $alias = '', bool $asArray = true): mixed
    {

        $where = [['alias', '=', $alias], ['site_id', '=', htcms_get_site_id()]];
        $moduleInfo = Module::withoutGlobalScopes()->where($where)->first();

        if ($moduleInfo === null) {
            return $asArray ? [] : null;
        }

        if ($asArray == true) {
            return $moduleInfo->toArray();
        }

        return $moduleInfo;
    }

    /**
     * If any module is enabled for seo
     */
    public function getSeoContent(): ?array
    {

        if ($this->foundSeoModule) {
            return $this->seoModuleInfo;
        }

        return null;
    }

    /**
     * Check if login is required
     */
    public function isLoginRequired(): bool
    {
        return $this->loginRequired;
    }

    /**
     * check if content is found
     * This works if module is flag as is_mandatory=1
     * and return data is zero
     */
    public function isContentFound(): bool
    {
        return $this->contentFound;
    }

    /**
     * Load module by alias
     */
    public function loadModuleByModuleAlias(string $alias = ''): array|string|null
    {
        $info = $this->getModuleInfo($alias, false);

        return $this->getModuleData($info);
    }

    /**
     * Get module props
     */
    public function getModuleProps(int $moduleId, int $siteId, int $platformId): array
    {
        $modulePropsData = ModuleProp::with('lang')->where([
            ['site_id', '=', $siteId],
            ['platform_id', '=', $platformId],
            ['module_id', '=', $moduleId],
        ])->get();

        $props = [];
        foreach ($modulePropsData as $prop) {
            $props[$prop->name] = $prop->lang?->value;
        }

        return $props;
    }
}
