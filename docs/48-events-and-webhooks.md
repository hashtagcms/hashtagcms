# Events and Webhooks

Every time someone saves data in the admin, HashtagCMS fires one event, `HashtagCms\Events\CmsDataChanged`. Your own
code can listen to it, and HashtagCMS can also POST it to other systems as a webhook. Use it to clear a CDN, update a
search index, send a Slack message, or sync another system, without changing HashtagCMS code.

The Java edition fires the same event with the same fields and the same webhook body.

## When it fires

| Action | When |
|---|---|
| `created` | a record is added in the admin |
| `updated` | a record is saved again |
| `deleted` | a record is deleted |
| `published` / `unpublished` | the publish switch is turned on or off |
| `sorted` | rows are reordered (modules, categories, festivals, gallery) |

It fires **after the database transaction commits** (`DB::afterCommit`), so a listener never sees data that was
rolled back. A listener that throws is logged and does not break the admin save.

## The event

| Property | Example | Meaning |
|---|---|---|
| `action` | `updated` | one of the actions above (`CmsDataChanged::UPDATED` etc.) |
| `resource` | `city` | the admin module (controller name) |
| `id` | `42` | the record's id (null for `sorted`) |
| `data` | `['name' => 'Pune', ...]` | the record as saved; language fields under `lang` |
| `before` | `['name' => 'Poona']` | for `updated`: only the fields that changed, with their old values; for `deleted`: the whole record |
| `user` | `['id' => 1, 'name' => 'Admin']` | who did it |
| `siteId` | `1` | the record's site, when it has one |
| `source` | `admin` | where the change came from |
| `occurredAt` | `2026-12-09T10:15:00Z` | when |

Passwords, tokens, secrets, fields starting with `_` and the model's `$hidden` fields are never included.

## Listening in your own code

```php
use HashtagCms\Events\CmsDataChanged;
use Illuminate\Support\Facades\Event;

// in a service provider's boot()
Event::listen(function (CmsDataChanged $event) {
    if ($event->is('city', CmsDataChanged::CREATED, CmsDataChanged::UPDATED)) {
        // $event->data['name'], $event->before, $event->user ...
    }
});
```

`is($resource, ...$actions)` matches the resource and, when you give actions, one of them. Make the listener
`ShouldQueue` if the work is slow.

## Webhooks

One webhook from `.env` (`RESOURCES` and `ACTIONS` are comma lists; leave them empty to receive everything):

```env
HASHTAGCMS_WEBHOOK_URL=https://example.com/hooks/cms
HASHTAGCMS_WEBHOOK_SECRET=change-me
HASHTAGCMS_WEBHOOK_RESOURCES=category,page
HASHTAGCMS_WEBHOOK_ACTIONS=created,updated,deleted
HASHTAGCMS_WEBHOOK_TIMEOUT=5
```

For more than one, list them in `config/hashtagcms.php` under `events.webhooks` (each with `url`, `secret`,
`resources`, `actions`).

Each matching change is sent by the queued job `DeliverCmsWebhook`, so a slow receiver never slows the admin (run a
queue worker; with `QUEUE_CONNECTION=sync` it is sent in the request). The request is a `POST` with this JSON body:

```json
{
  "event": "cms.data.changed",
  "action": "updated",
  "resource": "city",
  "id": 42,
  "data": { "name": "Pune" },
  "before": { "name": "Poona" },
  "user": { "id": 1, "name": "Admin" },
  "site_id": 1,
  "source": "admin",
  "occurred_at": "2026-12-09T10:15:00Z",
  "delivery_id": "6f1c..."
}
```

Headers: `X-HashtagCMS-Event: cms.data.changed`, `X-HashtagCMS-Delivery: <delivery_id>` and, when a secret is set,
`X-HashtagCMS-Signature: sha256=<hex HMAC-SHA256 of the raw body with the secret>`.

### Checking the signature

```php
$expected = 'sha256='.hash_hmac('sha256', $request->getContent(), $secret);
abort_unless(hash_equals($expected, (string) $request->header('X-HashtagCMS-Signature')), 401);
```

Use `delivery_id` to ignore a delivery you have already handled.

### Retries and safety

- A `2xx` answer is success. `408`, `429` and `5xx` (or no answer) are retried: 3 tries, waiting 10 s, then 60 s.
  Any other `4xx` fails the job at once.
- The URL goes through the same guard as service modules (`ServiceUrlGuard`): cloud metadata and link-local
  addresses are always blocked, and `HASHTAGCMS_SERVICE_ALLOWED_HOSTS` / `HASHTAGCMS_SERVICE_BLOCK_PRIVATE` apply.
