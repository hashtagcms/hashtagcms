<?php

namespace HashtagCms\Core\Middleware\Api;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * The public API reads site, lang, platform and the like as one value each. Sent as an array (?site[]=x) they used to
 * reach type-checked code and end in a 500 page; this answers a 400 in the API's JSON error shape instead.
 */
class SingleValueParams
{
    public const PARAMS = ['site', 'lang', 'platform', 'category', 'microsite', 'link_rewrite', 'limit', 'page', 'order',
        'category_id', 'page_id', 'parent_id', 'user_id', 'site_id', 'name', 'email', 'phone', 'comment'];

    public function handle(Request $request, Closure $next)
    {
        foreach (self::PARAMS as $param) {
            if (is_array($request->input($param))) {
                return response()->json([
                    'message' => "The $param parameter must be a single value.",
                    'status' => Response::HTTP_BAD_REQUEST,
                ], Response::HTTP_BAD_REQUEST);
            }
        }

        return $next($request);
    }
}
