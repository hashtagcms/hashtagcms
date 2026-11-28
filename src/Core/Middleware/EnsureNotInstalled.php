<?php

namespace HashtagCms\Core\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Schema;
use HashtagCms\Core\Utils\CacheKeys;
use HashtagCms\Models\SiteProp;

/**
 * Ensures installer routes cannot be executed once the site is marked
 * as installed in the database (`site_props.site_installed = 1`).
 */
class EnsureNotInstalled
{
    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @param  \Closure  $next
     * @return mixed
     */
    public function handle(Request $request, Closure $next)
    {
        if ($this->isSiteInstalled()) {
            // Preserve friendly browser redirect for GET /install
            if ($request->isMethod('GET') && !$request->expectsJson() && !$request->ajax() && trim($request->path(), '/') === 'install') {
                return redirect('/')->with(CacheKeys::CMS_MESSAGE, 'Site is already configured');
            }

            return response()->json([
                'success' => false,
                'isInstalled' => true,
                'error' => 'Site is already installed.',
            ], 403);
        }

        // During installation (before migrations or mid-install), Laravel's `database`
        // session driver can fail or lose the CSRF session when `sessions` is created
        // mid-flow. Use `file` for installer requests until installation completes.
        if (config('session.driver') === 'database') {
            config(['session.driver' => 'file']);
        }

        return $next($request);
    }

    /**
     * Safely check whether a database table exists.
     */
    protected function tableExists(string $table): bool
    {
        try {
            return Schema::hasTable($table);
        } catch (\Throwable $e) {
            return false;
        }
    }

    /**
     * Check DB state safely (allows installer to run before migrations exist).
     */
    protected function isSiteInstalled(): bool
    {
        try {
            if (!Schema::hasTable('site_props')) {
                return false;
            }

            $prop = SiteProp::where('name', '=', 'site_installed')->first();

            return $prop !== null && (string) $prop->value === '1';
        } catch (\Throwable $e) {
            // Database not yet migrated or unavailable — allow installer to proceed.
            return false;
        }
    }
}
