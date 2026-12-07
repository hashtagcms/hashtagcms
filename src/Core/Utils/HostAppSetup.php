<?php

namespace HashtagCms\Core\Utils;

/**
 * The changes both installers make to the Laravel app itself: app/Models/User.php extends HashtagCms\User,
 * Laravel's welcome route in routes/web.php is commented out, and public/storage is linked (storage:link). Neither one ever stops an install: what could not be
 * done comes back as warnings, which cms:install prints last and the browser installer shows on its last page.
 */
class HostAppSetup
{
    /** @return string[] the manual steps left, empty when every change is in place */
    public static function apply(): array
    {
        return array_values(array_filter([
            AppUserModel::switchOrWarning(),
            AppWelcomeRoute::commentOutOrWarning(),
            AppStorageLink::ensureOrWarning(),
        ]));
    }
}
