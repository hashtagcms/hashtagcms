<?php

namespace HashtagCms\Core\Utils;

/**
 * The two changes both installers make to the Laravel app itself: app/Models/User.php extends HashtagCms\User, and
 * Laravel's welcome route in routes/web.php is commented out. Neither one ever stops an install: what could not be
 * done comes back as warnings, which cms:install prints last and the browser installer shows on its last page.
 */
class HostAppSetup
{
    /** @return string[] the manual steps left, empty when both changes are in place */
    public static function apply(): array
    {
        return array_values(array_filter([
            AppUserModel::switchOrWarning(),
            AppWelcomeRoute::commentOutOrWarning(),
        ]));
    }
}
