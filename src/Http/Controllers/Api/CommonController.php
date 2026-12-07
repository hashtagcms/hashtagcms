<?php

namespace HashtagCms\Http\Controllers\Api;

use Illuminate\Http\Request;
use HashtagCms\Models\Site;
use HashtagCms\Models\Comment;
use HashtagCms\Core\Scopes\SiteScope;
use HashtagCms\Core\Utils\InternalKey;
use HashtagCms\Http\Traits\CommonLogic;
use Symfony\Component\HttpFoundation\Response;

class CommonController extends ApiBaseController
{
    use CommonLogic;

    /**
     * Submit Contact
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function contact(Request $request)
    {
        $data = $request->all();
        $validator = $this->validateData($data, $this->getContactRules());

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->getMessageBag()->toArray()], Response::HTTP_BAD_REQUEST);
        }

        //Resolve Site ID if not provided
        if (!isset($data['site_id'])) {
            $context = $request->input('site') ?? $request->header('x-site');
            if ($context) {
                $site = Site::where('context', $context)->first();
                $data['site_id'] = $site->id ?? null;
            }
        }

        if (empty($data['site_id'])) {
            return response()->json(['success' => false, 'message' => 'Site ID or Context is required'], Response::HTTP_BAD_REQUEST);
        }

        $this->saveContact($data);

        return response()->json(['success' => true, 'message' => 'Information have been saved successfully.'], Response::HTTP_OK);
    }

    /**
     * Subscribe
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function subscribe(Request $request)
    {
        $data = $request->all();
        $validator = $this->validateData($data, $this->getSubscriberRules());

        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->getMessageBag()->toArray()], Response::HTTP_BAD_REQUEST);
        }

        //Resolve Site ID if not provided
        if (!isset($data['site_id'])) {
            $context = $request->input('site') ?? $request->header('x-site');
            if ($context) {
                $site = Site::where('context', $context)->first();
                $data['site_id'] = $site->id ?? null;
            }
        }

        if (empty($data['site_id'])) {
            return response()->json(['success' => false, 'message' => 'Site ID or Context is required'], Response::HTTP_BAD_REQUEST);
        }

        $result = $this->saveSubscriber($data);

        return response()->json($result, Response::HTTP_OK);
    }

    /**
     * Comments of a category or page: GET public/common/v1/comments?site=&category_id=&page_id=&order=asc|desc.
     * Only the site's own, not deleted, and only the columns a page shows (no e-mail addresses).
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function comments(Request $request)
    {
        $siteId = $this->knownSiteId($request);
        if ($siteId === null) {
            return response()->json(['success' => false, 'message' => 'Site ID or Context is required.'], Response::HTTP_BAD_REQUEST);
        }
        $categoryId = $request->input('category_id');
        $pageId = $request->input('page_id');
        if (($categoryId !== null && $categoryId !== '' && !is_numeric($categoryId))
            || ($pageId !== null && $pageId !== '' && !is_numeric($pageId))) {
            return response()->json(['success' => false, 'message' => 'Invalid data format'], Response::HTTP_UNPROCESSABLE_ENTITY);
        }
        $categoryId = (int) $categoryId;
        $pageId = (int) $pageId;
        if ($categoryId <= 0 && $pageId <= 0) {
            return response()->json([], Response::HTTP_OK);
        }
        $order = strtolower((string) $request->input('order', 'desc')) === 'asc' ? 'asc' : 'desc';

        $query = Comment::withoutGlobalScope(SiteScope::class)
            ->select(['id', 'parent_id', 'name', 'comment', 'category_id', 'page_id', 'user_id', 'created_at'])
            ->where('site_id', $siteId);
        if ($categoryId > 0) {
            $query->where('category_id', $categoryId);
        }
        if ($pageId > 0) {
            $query->where('page_id', $pageId);
        }

        return response()->json($query->orderBy('id', $order)->get()->toArray(), Response::HTTP_OK);
    }

    /**
     * Save a comment: POST public/common/v1/comment with site, name, email, comment, category_id, page_id, parent_id.
     * The user is the bearer token's (Sanctum), else user_id when the caller has the internal key (a frontend that
     * signed the visitor in), else none.
     * @param Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function comment(Request $request)
    {
        $data = $request->all();
        $validator = $this->validateData($data, $this->getCommentRules(), $this->getCommentMessages());
        if ($validator->fails()) {
            return response()->json(['success' => false, 'message' => $validator->getMessageBag()->toArray()], Response::HTTP_BAD_REQUEST);
        }

        $siteId = $this->knownSiteId($request);
        if ($siteId === null) {
            return response()->json(['success' => false, 'message' => 'Site ID or Context is required.'], Response::HTTP_BAD_REQUEST);
        }

        foreach (['category_id', 'page_id', 'parent_id', 'user_id'] as $field) {
            if (isset($data[$field]) && $data[$field] !== '' && !is_numeric($data[$field])) {
                return response()->json(['success' => false, 'message' => 'Invalid data format'], Response::HTTP_UNPROCESSABLE_ENTITY);
            }
        }

        $userId = null;
        $user = auth('sanctum')->user();
        if ($user !== null) {
            $userId = $user->id;
        } elseif (InternalKey::matches($request) && !empty($data['user_id'])) {
            $userId = (int) $data['user_id'];
        }

        $saveData = [
            'site_id' => $siteId,
            'name' => $this->plainText($data['name']),
            'email' => $this->plainText($data['email']),
            'comment' => $this->plainText($data['comment']),
            'category_id' => $data['category_id'] ?? null,
            'page_id' => $data['page_id'] ?? null,
            'parent_id' => $data['parent_id'] ?? null,
            'user_id' => $userId,
        ];

        $success = true;
        $message = 'Comment has been posted.';
        try {
            Comment::withoutGlobalScope(SiteScope::class)->create($saveData);
        } catch (\Exception $exception) {
            logger()->error('Comment could not be saved: ' . $exception->getMessage());
            $success = false;
            $message = self::COMMENT_NOT_SAVED;
        }

        return response()->json([
            'success' => $success,
            'message' => $message,
            'site_id' => $siteId,
            // Comments on the same page (or category) of this site, not every site's.
            'count' => $this->threadCommentCount($siteId, $this->optionalId($saveData['category_id']), $this->optionalId($saveData['page_id'])),
        ], Response::HTTP_OK);
    }

    /** A numeric id from the request as an int, or null. */
    private function optionalId(mixed $value): ?int
    {
        return is_numeric($value) && (int) $value > 0 ? (int) $value : null;
    }

    /**
     * The id of the site named by site (or the x-site header), or null when there is none.
     */
    private function knownSiteId(Request $request): ?int
    {
        $context = $request->input('site') ?? $request->header('x-site');
        if (empty($context)) {
            return null;
        }
        $site = Site::where('context', trim((string) $context))->first();

        return $site ? (int) $site->id : null;
    }

    /**
     * Alias for subscribe() for backwards compatibility.
     */
    public function newsletter(Request $request)
    {
        return $this->subscribe($request);
    }
}
