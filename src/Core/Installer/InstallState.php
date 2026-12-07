<?php

namespace HashtagCms\Core\Installer;

use HashtagCms\Models\SiteProp;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;

/**
 * One answer to "is HashtagCMS installed?", used by the installer routes, the installer's save, the frontend and
 * cms:install.
 *
 * `site_props.site_installed = 1` says yes. That row can be lost (it is an ordinary site property), and the
 * installer must never open again on a live site because of it: anyone could then reset the admin. So when the
 * row is missing on a seeded database, the site still counts as installed if the installer left its marker file
 * (written on every finished install) or the admin (user 1) is no longer the seeded placeholder.
 */
class InstallState
{
    /** The seeded placeholder admin; the installer replaces it with the real one. */
    public const SEEDED_ADMIN_EMAIL = 'admin@admin.com';

    public static function markerFile(): string
    {
        return storage_path('app/hashtagcms-installed');
    }

    public static function isInstalled(): bool
    {
        try {
            if (! Schema::hasTable('site_props')) {
                return false;
            }

            $prop = SiteProp::withoutGlobalScopes()->withTrashed()->where('name', '=', 'site_installed')->first();
            if ($prop !== null && $prop->deleted_at === null) {
                return (string) $prop->value === '1';
            }

            // The row is gone (or soft-deleted). An empty database is a fresh install; a seeded one is not.
            if (! Schema::hasTable('sites') || DB::table('sites')->count() === 0) {
                return false;
            }

            if ($prop !== null && (string) $prop->value === '1') {
                return true;
            }

            if (is_file(self::markerFile())) {
                return true;
            }

            $admin = Schema::hasTable('users') ? DB::table('users')->where('id', 1)->first() : null;

            return $admin !== null && strtolower((string) $admin->email) !== self::SEEDED_ADMIN_EMAIL;
        } catch (\Throwable $e) {
            // Database not migrated yet or unavailable: the installer may run.
            return false;
        }
    }

    /** Called when an install finishes: the marker outlives the site_installed row. */
    public static function markInstalled(): void
    {
        try {
            $file = self::markerFile();
            if (! is_dir(dirname($file))) {
                @mkdir(dirname($file), 0775, true);
            }
            @file_put_contents($file, date('c') . PHP_EOL);
        } catch (\Throwable $e) {
            // Not fatal: site_installed = 1 still closes the installer.
        }
    }

    /** Fresh install (cms:install --fresh): the old marker must not close the new installer. */
    public static function clearMarker(): void
    {
        $file = self::markerFile();
        if (is_file($file)) {
            @unlink($file);
        }
    }
}
