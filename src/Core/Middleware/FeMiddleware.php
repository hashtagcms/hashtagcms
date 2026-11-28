<?php

namespace HashtagCms\Core\Middleware;

use Closure;
use HashtagCms\Core\Middleware\Traits\BaseInfo;

/**
 * Frontend Interceptor Middleware
 * Registered as 'interceptor' => HashtagCms\Http\Middleware\FeMiddleware::class
 */
class FeMiddleware
{
    use BaseInfo;

    protected $request;

    /**
     * Handle an incoming request.
     *
     * @param  \Illuminate\Http\Request  $request
     * @return mixed
     */
    public function handle($request, Closure $next)
    {
        $this->request = $request;

        $debugLogging = config('hashtagcmsadmin.cmsInfo.debug_logging', false);
        if ($debugLogging) {
            info('================== FeMiddleware: ['.$request->path().'] ====================');
        }
        $response = $this->process($this->request);
        if ($debugLogging) {
            info('================== End============================================');
        }

        if ($response instanceof \Symfony\Component\HttpFoundation\Response) {
            return $response;
        }

        return $next($this->request);
    }

    /**
     * Check if request should be processed
     *
     * @return bool
     */
    private function shouldProcess($path)
    {

        //Handle something special
        return true;

    }

    private function process($request)
    {

        $path = $request->path();

        if ($this->shouldProcess($path)) {

            return $this->setBaseInfo($request);

        }

        return null;

    }
}
