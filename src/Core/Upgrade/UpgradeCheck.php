<?php

namespace HashtagCms\Core\Upgrade;

use Illuminate\Database\Migrations\Migrator;

/**
 * What an app still has to do after `composer update` brought a new HashtagCMS: pending migrations, stale copies of
 * the admin and installer assets, an older admin-ui-kit in an app that builds its own admin, an older admin asset
 * version (?v=), a missing storage link, and published admin views that differ from the package.
 *
 * It only reads; every result carries the command that fixes it. Used by `php artisan cms:upgrade-check`.
 */
class UpgradeCheck
{
    public const OK = 'ok';
    public const TODO = 'todo';
    public const WARN = 'warn';
    public const SKIP = 'skip';

    public const KIT = '@hashtagcms/admin-ui-kit';

    private string $packageRoot;

    public function __construct(
        private ?Migrator $migrator = null,
        ?string $packageRoot = null,
        private ?string $basePath = null,
        private ?string $publicPath = null,
        private ?string $viewsPath = null,
    ) {
        $this->packageRoot = rtrim($packageRoot ?? dirname(__DIR__, 3), '/');
        $this->basePath = rtrim($basePath ?? base_path(), '/');
        $this->publicPath = rtrim($publicPath ?? public_path(), '/');
        $this->viewsPath = rtrim($viewsPath ?? resource_path('views/vendor/hashtagcms'), '/');
    }

    /**
     * @return list<array{key:string,status:string,title:string,detail:string,fix:?string}>
     */
    public function run(): array
    {
        return [
            $this->migrations(),
            $this->adminAssets(),
            $this->publishedAssets('installer', 'Installer assets'),
            $this->adminUiKit(),
            $this->assetVersion(),
            $this->storageLink(),
            $this->publishedViews(),
        ];
    }

    /** 1. HashtagCMS migrations that have not run yet. */
    public function migrations(): array
    {
        $title = 'Database';
        try {
            $migrator = $this->migrator ?? app('migrator');
            $files = $migrator->getMigrationFiles([$this->packageRoot . '/database/migrations']);
            if (! $migrator->repositoryExists()) {
                return $this->result('migrations', self::TODO, $title, 'HashtagCMS is not installed in this database.', 'php artisan cms:install');
            }
            $pending = array_values(array_diff(array_keys($files), $migrator->getRepository()->getRan()));
        } catch (\Throwable $e) {
            return $this->result('migrations', self::WARN, $title, 'Could not read the database: ' . $e->getMessage(), null);
        }

        if ($pending === []) {
            return $this->result('migrations', self::OK, $title, 'All HashtagCMS migrations have run.', null);
        }

        return $this->result('migrations', self::TODO, $title,
            count($pending) . ' migration(s) not run yet: ' . $this->sample($pending), 'php artisan migrate');
    }

    /** 2. The app's copy of the compiled admin (public/assets/hashtagcms/be). Skipped when the app builds its own admin. */
    public function adminAssets(): array
    {
        if ($this->appKitVersion() !== null) {
            return $this->result('admin_assets', self::SKIP, 'Admin assets',
                'Your app builds the admin itself (' . self::KIT . ' in package.json); see the admin-ui-kit line.', null);
        }

        return $this->publishedAssets('be', 'Admin assets');
    }

    /** Compares every file of the package's public/assets/<dir> with the app's public/assets/hashtagcms/<dir>. */
    public function publishedAssets(string $dir, string $title): array
    {
        $key = $dir === 'be' ? 'admin_assets' : $dir . '_assets';
        $source = $this->packageRoot . '/public/assets/' . $dir;
        $target = $this->publicPath . '/assets/hashtagcms/' . $dir;
        $fix = 'cp -R ' . $this->relative($source) . '/. ' . $this->relative($target) . '/';

        if (! is_dir($source)) {
            return $this->result($key, self::SKIP, $title, 'The package has no ' . $dir . ' assets.', null);
        }
        if (! is_dir($target)) {
            return $this->result($key, self::TODO, $title, 'Not published to ' . $this->relative($target) . '.', $fix);
        }

        $changed = [];
        foreach ($this->files($source) as $relative) {
            $mine = $target . '/' . $relative;
            if (! is_file($mine) || hash_file('xxh128', $mine) !== hash_file('xxh128', $source . '/' . $relative)) {
                $changed[] = $relative;
            }
        }

        if ($changed === []) {
            return $this->result($key, self::OK, $title, 'Your copy matches the package.', null);
        }

        return $this->result($key, self::TODO, $title,
            count($changed) . ' file(s) in ' . $this->relative($target) . ' are older or missing: ' . $this->sample($changed), $fix);
    }

    /** 3. An app that builds its own admin: its admin-ui-kit against the one this package is built with. */
    public function adminUiKit(): array
    {
        $title = 'admin-ui-kit';
        $mine = $this->appKitVersion();
        $wanted = $this->packageKitVersion();
        if ($mine === null) {
            return $this->result('admin_ui_kit', self::SKIP, $title, 'Your app does not build the admin itself.', null);
        }
        if ($wanted === null) {
            return $this->result('admin_ui_kit', self::SKIP, $title, 'The package does not name a kit version.', null);
        }
        if (version_compare($this->plainVersion($mine), $wanted, '>=')) {
            return $this->result('admin_ui_kit', self::OK, $title, "Your app uses {$mine} (package: {$wanted}).", null);
        }

        return $this->result('admin_ui_kit', self::TODO, $title, "Your app uses {$mine}; this HashtagCMS needs {$wanted}.",
            'npm install ' . self::KIT . '@' . $wanted . ' && npm run build');
    }

    /** 4. The admin asset version (?v=) must not be older than the package's, or browsers keep the old admin script. */
    public function assetVersion(): array
    {
        $title = 'Admin asset version';
        $current = (string) config('hashtagcmsadmin.cmsInfo.version', '');
        $shipped = $this->shippedAssetVersion();
        if ($shipped === null) {
            return $this->result('asset_version', self::SKIP, $title, 'The package does not name a default version.', null);
        }

        $currentTime = $this->versionTime($current);
        $shippedTime = $this->versionTime($shipped);
        if ($currentTime !== null && $shippedTime !== null && $currentTime >= $shippedTime) {
            return $this->result('asset_version', self::OK, $title, "BE_RESOURCE_VERSION {$current}.", null);
        }
        if ($current === $shipped) {
            return $this->result('asset_version', self::OK, $title, "BE_RESOURCE_VERSION {$current}.", null);
        }
        if ($currentTime === null && $current !== '') {
            return $this->result('asset_version', self::WARN, $title,
                "BE_RESOURCE_VERSION is {$current}; make sure it changes with every upgrade (package default: {$shipped}).",
                'php artisan cms:version-bump --be');
        }

        return $this->result('asset_version', self::TODO, $title,
            'BE_RESOURCE_VERSION ' . ($current === '' ? '(none)' : $current) . " is older than the package's {$shipped}, so browsers may keep the old admin script.",
            'php artisan cms:version-bump --be');
    }

    /** 5. public/storage, which serves uploaded media. */
    public function storageLink(): array
    {
        $title = 'Storage link';
        $link = $this->publicPath . '/storage';
        $links = array_keys((array) config('filesystems.links', []));
        if ($links !== [] && ! in_array($link, array_map(fn ($l) => rtrim((string) $l, '/'), $links), true)) {
            return $this->result('storage_link', self::SKIP, $title, 'Your app does not link public/storage.', null);
        }
        if (is_link($link) || is_dir($link)) {
            return $this->result('storage_link', self::OK, $title, 'public/storage exists.', null);
        }

        return $this->result('storage_link', self::TODO, $title, 'public/storage is missing, so uploaded images do not load.', 'php artisan storage:link');
    }

    /** 6. Admin views copied into resources/views/vendor/hashtagcms/be that differ from the package (only a warning). */
    public function publishedViews(): array
    {
        $title = 'Published admin views';
        $mine = $this->viewsPath . '/be';
        if (! is_dir($mine)) {
            return $this->result('admin_views', self::OK, $title, 'None published; the package views are used.', null);
        }

        $package = $this->packageRoot . '/resources/views/be';
        $differ = [];
        foreach ($this->files($mine) as $relative) {
            $theirs = $package . '/' . $relative;
            if (is_file($theirs) && hash_file('xxh128', $theirs) !== hash_file('xxh128', $mine . '/' . $relative)) {
                $differ[] = $relative;
            }
        }

        if ($differ === []) {
            return $this->result('admin_views', self::OK, $title, 'Your copies match the package.', null);
        }

        return $this->result('admin_views', self::WARN, $title,
            count($differ) . ' file(s) in ' . $this->relative($mine) . ' differ from the package (your edits, or an older copy): '
            . $this->sample($differ) . '. Compare them with ' . $this->relative($package) . '.', null);
    }

    // ---------------------------------------------------------------------------------------------------------------

    public function appKitVersion(): ?string
    {
        $json = $this->readJson($this->basePath . '/package.json');

        return $json['dependencies'][self::KIT] ?? $json['devDependencies'][self::KIT] ?? null;
    }

    public function packageKitVersion(): ?string
    {
        $json = $this->readJson($this->packageRoot . '/package.json');
        $version = $json['dependencies'][self::KIT] ?? $json['devDependencies'][self::KIT] ?? null;

        return $version === null ? null : $this->plainVersion($version);
    }

    /** The BE_RESOURCE_VERSION default in the package's own config/hashtagcmsadmin.php. */
    public function shippedAssetVersion(): ?string
    {
        $file = $this->packageRoot . '/config/hashtagcmsadmin.php';
        if (! is_file($file)) {
            return null;
        }

        return preg_match("/env\\(\\s*'BE_RESOURCE_VERSION'\\s*,\\s*'([^']+)'/", (string) file_get_contents($file), $m) ? $m[1] : null;
    }

    /** Versions are dates written ddMMyyyyHHmm (cms:version-bump adds seconds when needed). */
    public function versionTime(string $version): ?int
    {
        foreach (['dmYHis' => 14, 'dmYHi' => 12] as $format => $length) {
            if (strlen($version) === $length && ctype_digit($version)) {
                $date = \DateTimeImmutable::createFromFormat('!' . $format, $version);

                return $date === false ? null : $date->getTimestamp();
            }
        }

        return null;
    }

    private function plainVersion(string $version): string
    {
        return ltrim(trim($version), '^~=v ');
    }

    private function readJson(string $file): array
    {
        if (! is_file($file)) {
            return [];
        }
        $json = json_decode((string) file_get_contents($file), true);

        return is_array($json) ? $json : [];
    }

    /** @return list<string> paths relative to $dir, sorted */
    private function files(string $dir): array
    {
        $files = [];
        $iterator = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator($dir, \FilesystemIterator::SKIP_DOTS));
        foreach ($iterator as $file) {
            if ($file->isFile() && $file->getFilename() !== '.DS_Store') {
                $files[] = str_replace('\\', '/', substr($file->getPathname(), strlen($dir) + 1));
            }
        }
        sort($files);

        return $files;
    }

    private function relative(string $path): string
    {
        // The package as the app sees it (vendor/hashtagcms/hashtagcms), even when that is a link to another folder.
        $vendor = $this->basePath . '/vendor/hashtagcms/hashtagcms';
        if (str_starts_with($path, $this->packageRoot . '/') && realpath($vendor) === realpath($this->packageRoot)) {
            return 'vendor/hashtagcms/hashtagcms' . substr($path, strlen($this->packageRoot));
        }
        $base = $this->basePath . '/';

        return str_starts_with($path, $base) ? substr($path, strlen($base)) : $path;
    }

    private function sample(array $items): string
    {
        $shown = array_slice($items, 0, 3);

        return implode(', ', $shown) . (count($items) > 3 ? ' and ' . (count($items) - 3) . ' more' : '');
    }

    private function result(string $key, string $status, string $title, string $detail, ?string $fix): array
    {
        return compact('key', 'status', 'title', 'detail', 'fix');
    }
}
