<?php

namespace HashtagCms\Core\Utils;

/**
 * The admin needs the app's User model to extend HashtagCms\User (roles, rights, sites).
 * A new Laravel app's app/Models/User.php extends Illuminate's User, so the installer switches that one import line,
 * the same change the installation guide asks for. Any other User model is left alone.
 */
class AppUserModel
{
    public const STOCK_IMPORT = 'use Illuminate\Foundation\Auth\User as Authenticatable;';
    public const CMS_IMPORT = 'use HashtagCms\User as Authenticatable;';

    /**
     * @return string "already" (nothing to do), "updated", or "manual" (could not change it: do it by hand)
     */
    public static function useHashtagCmsUser(?string $path = null): string
    {
        $path = $path ?? config('hashtagcms.host_app.user_model', app_path('Models/User.php'));
        $model = config('auth.providers.users.model');
        if ($model && ($model === \HashtagCms\User::class || (class_exists($model) && is_subclass_of($model, \HashtagCms\User::class)))) {
            return 'already';
        }
        if (!is_file($path)) {
            return 'manual';
        }
        $source = (string) file_get_contents($path);
        if (str_contains($source, self::CMS_IMPORT)) {
            return 'already';
        }
        if (substr_count($source, self::STOCK_IMPORT) !== 1 || !is_writable($path)) {
            return 'manual';
        }

        return @file_put_contents($path, str_replace(self::STOCK_IMPORT, self::CMS_IMPORT, $source)) !== false ? 'updated' : 'manual';
    }

    /**
     * Switch the model if it can be done, and never stop the install over it.
     *
     * @return string|null null when the model is fine, otherwise the warning to show at the end of the install
     */
    public static function switchOrWarning(?string $path = null): ?string
    {
        try {
            $result = self::useHashtagCmsUser($path);
        } catch (\Throwable $e) {
            $result = 'manual';
        }

        return $result === 'manual' ? self::manualWarning() : null;
    }

    /** The manual step, spelled out, for when the installer could not change app/Models/User.php itself. */
    public static function manualWarning(): string
    {
        return 'HashtagCMS could not change app/Models/User.php (it is customised, missing or not writable). '
            . 'The admin will not load until you do this by hand: open app/Models/User.php and replace the line '
            . '"' . self::STOCK_IMPORT . '" with "' . self::CMS_IMPORT . '". '
            . 'If your User class extends another base class, make that class extend HashtagCms\\User instead.';
    }
}
