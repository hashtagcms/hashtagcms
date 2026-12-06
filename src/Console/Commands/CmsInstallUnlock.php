<?php

namespace HashtagCms\Console\Commands;

use HashtagCms\Core\Installer\InstallClaim;
use Illuminate\Console\Command;

/**
 * Frees the browser installer when the browser that opened /install first is not the one you want to finish with.
 * The next browser to open /install gets it.
 */
class CmsInstallUnlock extends Command
{
    protected $signature = 'cms:install-unlock';

    protected $description = '[#CMS]: Free the browser installer, so the next browser that opens /install can run it';

    public function handle(): int
    {
        $claim = InstallClaim::make();
        $this->info($claim->release()
            ? 'The installer is free. The next browser that opens /install can run it.'
            : 'No browser holds the installer.');

        return self::SUCCESS;
    }
}
