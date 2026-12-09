<?php

namespace HashtagCms\Events;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Foundation\Events\Dispatchable;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Log;

/**
 * Fired after a CMS record is created, updated, deleted, published, unpublished or sorted, once the change is
 * committed. Listen with a normal Laravel listener:
 *
 *     Event::listen(CmsDataChanged::class, function (CmsDataChanged $e) {
 *         if ($e->is('page', 'published')) { ... }
 *     });
 *
 * The same event, with the same fields, exists in HashtagCMS Java (org.hashtagcms.core.event.CmsDataChanged), and
 * configured webhooks (hashtagcms.events.webhooks) receive toPayload() as JSON. Hidden columns (passwords, tokens)
 * are never included.
 */
class CmsDataChanged
{
    use Dispatchable;

    public const CREATED = 'created';
    public const UPDATED = 'updated';
    public const DELETED = 'deleted';
    public const PUBLISHED = 'published';
    public const UNPUBLISHED = 'unpublished';
    public const SORTED = 'sorted';

    /** The event name webhooks carry. */
    public const NAME = 'cms.data.changed';

    /** Never sent in an event, whatever the model's $hidden says. */
    public const ALWAYS_HIDDEN = ['password', 'remember_token', 'api_token', 'secret', 'token',
        'two_factor_secret', 'two_factor_recovery_codes'];

    public string $occurredAt;

    /**
     * @param  string  $action  created, updated, deleted, published, unpublished or sorted
     * @param  string  $resource  the admin module, e.g. "city"
     * @param  mixed  $id  the record's id, or null for a sort
     * @param  array|null  $data  the saved values (null on delete)
     * @param  array|null  $before  old values: on update only the fields that changed, on delete the whole record
     * @param  array|null  $user  who made the change (id, name), or null for the system
     * @param  int|null  $siteId  the record's site, when it has one
     * @param  string  $source  admin, api, cli or system
     */
    public function __construct(
        public string $action,
        public string $resource,
        public mixed $id = null,
        public ?array $data = null,
        public ?array $before = null,
        public ?array $user = null,
        public ?int $siteId = null,
        public string $source = 'admin',
    ) {
        $this->occurredAt = gmdate('Y-m-d\TH:i:s\Z');
    }

    /** Whether this is the given resource (any when null or "*") and one of the given actions (any when none). */
    public function is(?string $resource, string ...$actions): bool
    {
        if ($resource !== null && $resource !== '*' && strcasecmp($resource, $this->resource) !== 0) {
            return false;
        }
        if ($actions === []) {
            return true;
        }
        foreach ($actions as $a) {
            if ($a === '*' || strcasecmp($a, $this->action) === 0) {
                return true;
            }
        }

        return false;
    }

    /** The JSON shape shared with Java and sent to webhooks. */
    public function toPayload(): array
    {
        return [
            'event' => self::NAME,
            'action' => $this->action,
            'resource' => $this->resource,
            'id' => $this->id,
            'data' => $this->data,
            'before' => $this->before,
            'user' => $this->user,
            'site_id' => $this->siteId,
            'source' => $this->source,
            'occurred_at' => $this->occurredAt,
        ];
    }

    /**
     * Fires an admin change by the signed-in user once the current transaction commits (right away when there is
     * none). Hidden columns of $model are left out. A failing listener is logged and never breaks the save.
     */
    public static function fireAdmin(string $action, string $resource, mixed $id, ?array $data, ?array $before, ?Model $model = null): void
    {
        $data = self::clean($data, $model);
        $before = self::clean($before, $model);
        $user = auth()->user();
        $siteId = $data['site_id'] ?? $before['site_id'] ?? null;
        $event = new self($action, $resource, $id, $data, $before,
            $user ? ['id' => $user->id, 'name' => $user->name] : null,
            is_numeric($siteId) ? (int) $siteId : null, 'admin');

        DB::afterCommit(function () use ($event) {
            try {
                event($event);
            } catch (\Throwable $e) {
                Log::warning("A CmsDataChanged listener failed for {$event->resource} {$event->action}: ".$e->getMessage());
            }
        });
    }

    /** The old values of the fields this save changes, or null when none changed. */
    public static function changedBefore(?array $old, ?array $new): ?array
    {
        if ($old === null || $new === null) {
            return null;
        }
        $out = [];
        foreach ($new as $key => $value) {
            if (! array_key_exists($key, $old)) {
                continue;
            }
            $was = $old[$key];
            $same = ($was === null || $value === null)
                ? ($was === null && ($value === null || $value === ''))
                : ((is_numeric($was) && is_numeric($value)) ? $was == $value : (string) $was === (string) (is_array($value) ? json_encode($value) : $value));
            if (! $same) {
                $out[$key] = $was;
            }
        }

        return $out === [] ? null : $out;
    }

    private static function clean(?array $values, ?Model $model): ?array
    {
        if ($values === null) {
            return null;
        }
        $hidden = array_map('strtolower', $model ? $model->getHidden() : []);
        $out = [];
        foreach ($values as $k => $v) {
            $key = strtolower((string) $k);
            if ($key === '' || str_starts_with($key, '_') || in_array($key, self::ALWAYS_HIDDEN, true)
                || str_contains($key, 'password') || in_array($key, $hidden, true)) {
                continue;
            }
            $out[$k] = $v instanceof \DateTimeInterface ? $v->format('Y-m-d\TH:i:s\Z') : $v;
        }

        return $out;
    }
}
