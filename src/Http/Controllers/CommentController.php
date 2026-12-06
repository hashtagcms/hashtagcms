<?php

namespace HashtagCms\Http\Controllers;

use Illuminate\Http\Request;
use Illuminate\Support\Facades\Validator;
use HashtagCms\Http\Traits\CommonLogic;
use HashtagCms\Models\Comment;

class CommentController extends FrontendBaseController
{
    use CommonLogic;

    /**
     * Render page (@override)
     *
     * @return array|\Illuminate\Contracts\View\Factory|\Illuminate\View\View
     */
    public function index(Request $request)
    {
        return redirect()->intended('/');

    }

    /**
     * Save comments
     *
     * @return \Illuminate\Http\JsonResponse|\Illuminate\Http\RedirectResponse
     */
    public function saveComment(Request $request)
    {

        $rules = ['name' => 'required|max:255|string',
            'email' => 'required|max:255|email',
            'comment' => 'required|string'];
        $validator = Validator::make($request->all(), $rules);
        //If error
        if ($validator->fails()) {

            if ($request->ajax()) {
                $msg = ['success' => false, 'errors' => $validator->getMessageBag()->toArray()];

                return response()->json($msg, 400);
            } else {

                return redirect()->back()
                    ->withErrors($validator)
                    ->withInput();
            }

        }

        // Only the fields a visitor fills in; the site and the user come from the request, never from the form.
        $data = [];
        foreach (['name', 'email', 'comment'] as $field) {
            $data[$field] = $this->plainText($request->input($field));
        }
        foreach (['category_id', 'page_id', 'parent_id'] as $field) {
            $value = $request->input($field);
            $data[$field] = is_numeric($value) ? (int) $value : null;
        }
        $data['site_id'] = htcms_get_site_id();

        $user = auth()->user();
        $data['user_id'] = $user?->id;

        $message = 'Comment has been posted.';
        $success = true;
        try {
            Comment::create($data);
        } catch (\Exception $exception) {
            logger()->error('Comment could not be saved: ' . $exception->getMessage());
            $message = self::COMMENT_NOT_SAVED;
            $success = false;
        }

        $count = $this->threadCommentCount((int) $data['site_id'], $data['category_id'], $data['page_id']);

        $rData = ['success' => $success, 'message' => $message, 'data' => $data, 'count' => $count];

        if ($request->ajax()) {
            return response()->json($rData, 200);
        }

        return redirect()->back()->with('results', $rData);
    }

    /**
     * Fetch a page's or category's comments for the current site: category_id and/or page_id, order asc or desc
     * (default desc). Without either id the list is empty. E-mail addresses are never included.
     */
    public function getComments(Request $request): array
    {
        // Ids that aren't numbers count as none; at least one is needed, as in the API's comments endpoint.
        $category_id = is_numeric($request->input('category_id')) ? (int) $request->input('category_id') : 0;
        $page_id = is_numeric($request->input('page_id')) ? (int) $request->input('page_id') : 0;
        if ($category_id <= 0 && $page_id <= 0) {
            return [];
        }
        $order = strtolower((string) $request->input('order', 'desc')) === 'asc' ? 'asc' : 'desc';

        // Never the commenters' e-mail addresses: this list is public.
        $comment = Comment::select(['id', 'parent_id', 'name', 'comment', 'category_id', 'page_id', 'user_id', 'created_at']);
        if ($category_id > 0) {
            $comment->where('category_id', '=', $category_id);
        }
        if ($page_id > 0) {
            $comment->where('page_id', '=', $page_id);
        }

        return $comment->orderBy('id', $order)->get()->toArray();
    }
}
