<?php

namespace HashtagCms\Core\Providers;

use Illuminate\Support\ServiceProvider;
use HashtagCms\Core\Common;
use HashtagCms\Core\Main\DataLoader;
use HashtagCms\Core\Main\InfoLoader;
use HashtagCms\Core\Main\LayoutManager;
use HashtagCms\Core\Main\ModuleLoader;
use HashtagCms\Core\Main\SessionManager;

class FeServiceProvider extends ServiceProvider
{
    /**
     * Register per-request scoped services so mutable request state
     * never leaks across requests (e.g. under Octane or multi-request tests).
     *
     * @return void
     */
    public function register()
    {
        $this->app->scoped('HashtagCms', function () {
            return new Common();
        });

        $this->app->scoped('HashtagCmsInfoLoader', function () {
            return new InfoLoader();
        });

        $this->app->scoped('HashtagCmsModuleLoader', function () {
            return new ModuleLoader();
        });

        $this->app->scoped('HashtagCmsLayoutManager', function () {
            return new LayoutManager();
        });

        $this->app->scoped('HashtagCmsCache', function () {
            return new SessionManager();
        });

        $this->app->scoped('HashtagCmsDataLoader', function () {
            return new DataLoader();
        });
    }

    /**
     * Bootstrap services.
     *
     * @return void
     */
    public function boot()
    {
        //
    }
}
