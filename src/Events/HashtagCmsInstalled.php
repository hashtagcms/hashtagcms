<?php

namespace HashtagCms\Events;

use Illuminate\Foundation\Events\Dispatchable;

/**
 * Fired once the CMS is in the database: core tables migrated, the core data seeded (site 1, user 1, the core
 * admin modules) and the packages' own migrations run.
 *
 * Packages listen for it to add their admin modules, permissions and other data, which need seeded rows (a
 * migration runs too early for that on a fresh install). Fired by `cms:install`, by the browser installer after
 * its seed step, and by `cms:packages-register` for a package added to a site that is already installed. It can
 * fire more than once, so listeners must be idempotent (upsert by a natural key).
 */
class HashtagCmsInstalled
{
    use Dispatchable;

    /**
     * @param  string  $source  where it was fired: "console", "browser" or "packages-register"
     */
    public function __construct(public string $source = 'console')
    {
    }
}
