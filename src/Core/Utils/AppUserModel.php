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
        $path = $path ?? app_path('Models/User.php');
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

        return file_put_contents($path, str_replace(self::STOCK_IMPORT, self::CMS_IMPORT, $source)) !== false ? 'updated' : 'manual';
    }
}
