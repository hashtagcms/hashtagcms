<?php

namespace HashtagCms\Core\Utils;

/**
 * Uploaded media is saved under storage/app/public and served from public/storage, which is a link Laravel only
 * makes when somebody runs `php artisan storage:link`. Without it every uploaded image answers 403/404, so both
 * installers make the link. A link (or a real folder) that is already there is left exactly as it is.
 */
class AppStorageLink
{
    /**
     * @param array<string,string>|null $links link => target; null reads config('filesystems.links')
     * @return string "none" (every link is already there), "linked", or "manual" (could not make it: do it by hand)
     */
    public static function ensure(?array $links = null): string
    {
        $links = $links ?? config('hashtagcms.host_app.storage_links')
            ?? config('filesystems.links', [public_path('storage') => storage_path('app/public')]);

        $result = 'none';
        foreach ((array) $links as $link => $target) {
            // Already linked, or the host app keeps a real folder there (some hosts do): nothing to do.
            if (is_link($link) || file_exists($link)) {
                continue;
            }
            if (! is_dir($target) && ! @mkdir($target, 0755, true) && ! is_dir($target)) {
                return 'manual';
            }
            if (! is_dir(dirname($link)) || ! function_exists('symlink') || ! @symlink($target, $link)) {
                return 'manual';
            }
            $result = 'linked';
        }

        return $result;
    }

    /**
     * Make the link if it can be done, and never stop the install over it.
     *
     * @return string|null null when uploads can be served, otherwise the warning to show at the end of the install
     */
    public static function ensureOrWarning(?array $links = null): ?string
    {
        try {
            $result = self::ensure($links);
        } catch (\Throwable $e) {
            $result = 'manual';
        }

        return $result === 'manual'
            ? 'Uploaded images will not show until public/storage links to storage/app/public: run "php artisan storage:link" (or create that link by hand if the server does not allow symlinks).'
            : null;
    }
}
