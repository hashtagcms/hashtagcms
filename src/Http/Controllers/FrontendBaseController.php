<?php

namespace HashtagCms\Http\Controllers;

use Illuminate\Http\Request;
use HashtagCms\Core\Main\LayoutManager;
use HashtagCms\Core\Traits\FeEssential;
use Symfony\Component\HttpFoundation\Response;

/****
 * Class FrontendBaseController
 * Renderer
 * @package HashtagCms\Http\Controllers
 */

class FrontendBaseController extends Controller
{
    use FeEssential;
    
    /**
     * The request instance.
     *
     * @var \Illuminate\Http\Request
     */
    protected $request;

    public function __construct(Request $request)
    {
        // Store the request for potential use in child classes
        $this->request = $request;
        
        // Note: Child controllers should call parent::__construct($request) AFTER registering their middleware
        // This ensures that middleware registered in child controllers is properly applied
    }

    /**
     * Load data
     * InfoKeeper already has site, category, platform, and category info (Interceptor Middleware)
     */
    public function index(Request $request)
    {
        $infoLoader = app()->HashtagCms->infoLoader();
        $layoutManager = app()->HashtagCms->layoutManager();
        try {
            $data = $layoutManager->init();
            $isContentRequired = LayoutManager::getMandatoryCheck();

            if (isset($data['status']) && $data['status'] != 200) {
                abort($data['status'], $data['message']);
            }

            //check mandatory module
            if (isset($data['isContentFound']) && $data['isContentFound'] == false && $isContentRequired == true) {
                logger()->error('Content not found!');
                abort(Response::HTTP_NOT_FOUND, 'Content not found!');
            }

            // Never from the login page itself: a module on it that lists a members-only page would mark the
            // login page as members-only too, and it would send guests to itself until the browser gave up.
            if (isset($data['isLoginRequired']) && $data['isLoginRequired'] && auth()->guest()
                && !$request->is('login', '*/login', '*/*/login')) {
                $redirectUrl = request()->getRequestUri();

                return redirect("/login?redirect=" . urlencode($redirectUrl));
            }

        } catch (NotFoundExceptionInterface|ContainerExceptionInterface $e) {
            logger()->error('Error loading page: ' . $e->getMessage());
            abort(500, app()->environment('production') ? 'Server Error' : $e->getMessage());
        }

        return $layoutManager->viewMaster($layoutManager->getBaseIndex(), [], []);
    }

    /**
     * Set module mandatory check
     */
    public function setModuleMandatoryCheck(bool $value): void
    {
        LayoutManager::setMandatoryCheck($value); // this will check module mandatory false
    }
}
