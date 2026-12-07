<?php

namespace HashtagCms\Http\Traits;

use Illuminate\Support\Facades\Validator;
use HashtagCms\Models\Contact;
use HashtagCms\Models\Subscriber;

trait CommonLogic
{

    /**
     * Get Contact Validation Rules
     * @return array
     */
    public function getContactRules(): array
    {
        return [
            'name' => 'required|max:255|string',
            'email' => 'required|max:255|email',
            'phone' => 'nullable|max:16|string',
            'comment' => 'required|string',
            'site_id' => 'nullable|integer'
        ];
    }

    /**
     * Get Comment Validation Rules
     * @return array
     */
    public function getCommentRules(): array
    {
        return [
            'name' => 'required|max:255|string',
            'email' => 'required|max:255|email',
            'comment' => 'required|string',
            // A comment always belongs to a category (and optionally to a page in it): say so up front
            // instead of failing at insert time with "could not be posted".
            'category_id' => 'required|integer',
            'page_id' => 'nullable|integer',
            'parent_id' => 'nullable|integer',
        ];
    }

    /** Messages for {@see getCommentRules()}. */
    public function getCommentMessages(): array
    {
        return [
            'category_id.required' => 'category_id is required: a comment belongs to a category (and optionally a page in it).',
            'category_id.integer' => 'category_id must be a number.',
            'page_id.integer' => 'page_id must be a number.',
            'parent_id.integer' => 'parent_id must be a number.',
        ];
    }

    /**
     * Get Subscriber Validation Rules
     * @return array
     */
    public function getSubscriberRules(): array
    {
        return [
            'email' => 'required|max:255|email',
            'site_id' => 'nullable|integer'
        ];
    }

    /**
     * Validate Data
     * @param array $data
     * @param array $rules
     * @return \Illuminate\Contracts\Validation\Validator
     */
    public function validateData(array $data, array $rules, array $messages = []): \Illuminate\Contracts\Validation\Validator
    {
        return Validator::make($data, $rules, $messages);
    }

    /**
     * Save Contact Logic
     * @param array $data
     * @return Contact
     */
    public function saveContact(array $data)
    {
        // A public form is plain text. The admin lists show these values as HTML, so no markup is kept.
        foreach (['name', 'email', 'phone', 'comment'] as $field) {
            if (isset($data[$field])) {
                $data[$field] = $this->plainText($data[$field]);
            }
        }

        // whitelist fields
        $saveData = \Illuminate\Support\Arr::only($data, ['name', 'email', 'phone', 'comment', 'site_id']);

        return Contact::create($saveData);
    }

    /**
     * The number of comments on the page (or, without a page, the category) a comment was posted to, in one site.
     * Public answers count only that thread, never every site's comments.
     */
    protected function threadCommentCount(int $siteId, ?int $categoryId, ?int $pageId): int
    {
        if (empty($categoryId) && empty($pageId)) {
            return 0;
        }
        $query = \HashtagCms\Models\Comment::withoutGlobalScope(\HashtagCms\Core\Scopes\SiteScope::class)
            ->where('site_id', $siteId);
        if (!empty($pageId)) {
            $query->where('page_id', $pageId);
        } else {
            $query->where('category_id', $categoryId);
        }

        return $query->count();
    }

    /** The answer to a visitor when a comment could not be saved; the real error goes to the log. */
    public const COMMENT_NOT_SAVED = 'Your comment could not be posted. Please try again later.';

    /**
     * Text from a public form with every tag and script block removed.
     * @param mixed $value
     * @return string
     */
    protected function plainText($value): string
    {
        $value = is_scalar($value) ? (string) $value : '';
        if (function_exists('sanitize')) {
            $value = sanitize($value);
        }

        return trim(strip_tags($value));
    }

    /**
     * Save Subscriber Logic
     * @param array $data
     * @return array
     */
    public function saveSubscriber(array $data): array
    {
        if (Subscriber::where('email', $data['email'])->where('site_id', $data['site_id'])->count() == 0) {

            // whitelist fields
            $saveData = \Illuminate\Support\Arr::only($data, ['email', 'site_id']);
            $saveData['email'] = $this->plainText($saveData['email'] ?? '');

            Subscriber::create($saveData);
            return ['success' => true, 'message' => 'Thank you.'];
        } else {
            // The same answer as a new subscription, so the form doesn't tell anyone which emails are on the list.
            return ['success' => true, 'message' => 'Thank you.'];
        }
    }

}
