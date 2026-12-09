<?php

namespace HashtagCms\Listeners;

use HashtagCms\Events\CmsDataChanged;
use HashtagCms\Jobs\DeliverCmsWebhook;
use Illuminate\Support\Str;

/**
 * Queues one delivery per configured webhook (hashtagcms.events.webhooks) that wants the event. Registered only when
 * at least one webhook is configured. Java: org.hashtagcms.admin.events.WebhookDispatcher.
 */
class SendCmsWebhooks
{
    public function handle(CmsDataChanged $event): void
    {
        foreach ((array) config('hashtagcms.events.webhooks', []) as $i => $hook) {
            if (! self::wants($hook, $event)) {
                continue;
            }
            $body = $event->toPayload();
            $body['delivery_id'] = 'wh_'.str_replace('-', '', (string) Str::uuid());
            // The secret stays in config: the job carries only which webhook it is.
            DeliverCmsWebhook::dispatch($i, (string) $hook['url'], $body);
        }
    }

    public static function wants(mixed $hook, CmsDataChanged $event): bool
    {
        if (! is_array($hook) || empty($hook['url'])) {
            return false;
        }
        $resources = self::list($hook['resources'] ?? []);
        $actions = self::list($hook['actions'] ?? []);
        $resourceOk = $resources === [] || collect($resources)->contains(fn ($r) => $event->is($r));
        $actionOk = $actions === [] || $event->is(null, ...$actions);

        return $resourceOk && $actionOk;
    }

    private static function list(mixed $value): array
    {
        $items = is_array($value) ? $value : explode(',', (string) $value);

        return array_values(array_filter(array_map('trim', $items), fn ($v) => $v !== ''));
    }
}
