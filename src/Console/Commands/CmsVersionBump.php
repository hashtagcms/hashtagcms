<?php

namespace HashtagCms\Console\Commands;

use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Core\Utils\RedisCacheManager;
use Illuminate\Console\Command;

/**
 * Bumps the asset versions that are added to CSS, JS and image addresses as "?v=", so browsers and CDNs fetch the
 * new files after a release:
 *   FE_RESOURCE_VERSION  the frontend theme assets (%{version}%, htcms_get_css_resource() and friends)
 *   BE_RESOURCE_VERSION  the admin panel assets (htcms_admin_asset())
 *
 * It writes the new value to .env, re-caches the config if it was cached, and clears the cached load-data API
 * responses, which carry the theme header and footer with the version already in them.
 */
class CmsVersionBump extends Command
{
    public const FE_KEY = 'FE_RESOURCE_VERSION';
    public const BE_KEY = 'BE_RESOURCE_VERSION';

    protected $signature = 'cms:version-bump
        {--fe : Bump only the frontend asset version (FE_RESOURCE_VERSION)}
        {--be : Bump only the admin asset version (BE_RESOURCE_VERSION)}
        {--set= : Use this value instead of the current date and time (letters, digits, dot, dash, underscore)}
        {--show : Only show the current versions}';

    protected $description = '[#CMS]: Bump the frontend and/or admin asset version (?v=) so browsers fetch new CSS and JS';

    public function handle(): int
    {
        if ($this->option('show')) {
            $this->line(self::FE_KEY . '=' . \HashtagCms\Core\Utils\AssetVersion::current());
            $this->line(self::BE_KEY . '=' . config('hashtagcmsadmin.cmsInfo.version', ''));

            return self::SUCCESS;
        }

        $keys = [];
        if ($this->option('fe') || !$this->option('be')) {
            $keys[self::FE_KEY] = (string) \HashtagCms\Core\Utils\AssetVersion::current();
        }
        if ($this->option('be') || !$this->option('fe')) {
            $keys[self::BE_KEY] = (string) config('hashtagcmsadmin.cmsInfo.version', '');
        }

        $set = $this->option('set');
        if ($set !== null && !self::isValidVersion($set)) {
            $this->error('The version may only contain letters, digits, ".", "-" and "_" (at most 40 characters).');

            return self::INVALID;
        }

        $envFile = $this->laravel->environmentFilePath();
        if (!is_file($envFile) || !is_writable($envFile)) {
            $this->error("Cannot write {$envFile}. Set " . implode(' and ', array_keys($keys)) . ' there yourself.');

            return self::FAILURE;
        }

        $env = file_get_contents($envFile);
        foreach ($keys as $key => $current) {
            $next = $set ?? self::nextVersion($current);
            $env = self::writeEnvValue($env, $key, $next);
            $this->info("{$key}: " . ($current === '' ? '(none)' : $current) . " -> {$next}");
        }
        file_put_contents($envFile, $env);

        if ($this->laravel->configurationIsCached()) {
            $this->call('config:cache');
        }

        if (isset($keys[self::FE_KEY])) {
            $cleared = RedisCacheManager::clearByPattern('*' . RedisCacheManager::getApiPrefix() . CacheKeys::LOAD_DATA . '_*');
            if ($cleared > 0) {
                $this->line("Cleared {$cleared} cached load-data responses.");
            }
        }

        $this->line('If you run a long-lived server (Octane, a queue worker), restart it to pick up the new version.');

        return self::SUCCESS;
    }

    /** The current date and time (ddMMyyyyHHmm, as the shipped defaults); with seconds if that is the current value. */
    public static function nextVersion(string $current, ?\DateTimeInterface $now = null): string
    {
        $now = $now ?? new \DateTimeImmutable();
        $next = $now->format('dmYHi');

        return $next === $current ? $now->format('dmYHis') : $next;
    }

    public static function isValidVersion(string $value): bool
    {
        return (bool) preg_match('/^[A-Za-z0-9._-]{1,40}$/', $value);
    }

    /** Sets KEY=value in the .env text: replaces the line if there is one (commented-out lines are left alone), else adds it. */
    public static function writeEnvValue(string $env, string $key, string $value): string
    {
        $pattern = '/^' . preg_quote($key, '/') . '=.*$/m';
        if (preg_match($pattern, $env)) {
            return preg_replace($pattern, $key . '=' . $value, $env, 1);
        }
        if ($env !== '' && !str_ends_with($env, "\n")) {
            $env .= "\n";
        }

        return $env . $key . '=' . $value . "\n";
    }
}
