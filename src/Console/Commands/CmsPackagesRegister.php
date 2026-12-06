<?php

namespace HashtagCms\Console\Commands;

use HashtagCms\Core\Installer\InstallStepFailed;
use HashtagCms\Core\Installer\InstallSteps;
use Illuminate\Console\Command;

/**
 * For a package added to a site that is already installed: runs its migrations and fires HashtagCmsInstalled, so
 * it adds its admin modules and permissions the same way it would during cms:install.
 */
class CmsPackagesRegister extends Command
{
    protected $signature = 'cms:packages-register';

    protected $description = '[#CMS]: Run package migrations and let packages register their admin modules';

    public function handle(InstallSteps $steps)
    {
        try {
            $steps->migratePackages();
            $steps->announce('packages-register');
        } catch (InstallStepFailed $e) {
            $this->error($e->getMessage());

            return self::FAILURE;
        }
        $this->info('Package migrations ran and packages were told to register their modules.');

        return self::SUCCESS;
    }
}
