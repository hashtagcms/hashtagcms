<?php

namespace HashtagCms\Jobs;

use HashtagCms\Core\Utils\ServiceUrlGuard;
use HashtagCms\Events\CmsDataChanged;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Log;

/**
 * Sends one webhook: POSTs the event JSON, signed with the webhook's secret (X-HashtagCMS-Signature:
 * sha256=<hex HMAC of the body>). 2xx is a success; 408, 429, 5xx and network errors are retried; any other answer,
 * or a refused URL, fails at once. Java: org.hashtagcms.admin.events.WebhookJobHandler.
 */
class DeliverCmsWebhook implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable;

    public int $tries = 3;

    public function __construct(public int|string $webhook, public string $url, public array $body)
    {
    }

    public function backoff(): array
    {
        return [10, 60, 600];
    }

    public function handle(): void
    {
        $refusal = ServiceUrlGuard::refusal($this->url);
        if ($refusal !== null) {
            Log::warning("Webhook URL refused: {$refusal}");
            $this->fail(new \RuntimeException("Webhook URL refused: {$refusal}"));

            return;
        }
        $json = json_encode($this->body, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        $headers = [
            'Content-Type' => 'application/json',
            'User-Agent' => 'HashtagCMS-Webhook',
            'X-HashtagCMS-Event' => CmsDataChanged::NAME,
            'X-HashtagCMS-Delivery' => (string) ($this->body['delivery_id'] ?? ''),
        ];
        $secret = $this->secret();
        if ($secret !== null && $secret !== '') {
            $headers['X-HashtagCMS-Signature'] = 'sha256='.self::sign($secret, $json);
        }
        $timeout = (int) config('hashtagcms.events.webhook_timeout', 5);
        $response = Http::withHeaders($headers)->timeout(max(1, $timeout))->withoutRedirecting()
            ->withBody($json, 'application/json')->post($this->url);
        $code = $response->status();
        if ($code >= 200 && $code < 300) {
            return;
        }
        $message = "Webhook {$this->url} answered {$code}";
        if ($code === 408 || $code === 429 || $code >= 500) {
            throw new \RuntimeException($message); // retried
        }
        Log::warning($message);
        $this->fail(new \RuntimeException($message));
    }

    /** Hex HMAC-SHA256 of the body: receivers compare it with X-HashtagCMS-Signature (after "sha256="). */
    public static function sign(string $secret, string $body): string
    {
        return hash_hmac('sha256', $body, $secret);
    }

    private function secret(): ?string
    {
        $hooks = (array) config('hashtagcms.events.webhooks', []);
        $hook = $hooks[$this->webhook] ?? null;
        if (is_array($hook) && ($hook['url'] ?? null) === $this->url) {
            return $hook['secret'] ?? null;
        }
        foreach ($hooks as $h) {
            if (is_array($h) && ($h['url'] ?? null) === $this->url) {
                return $h['secret'] ?? null;
            }
        }

        return null;
    }
}
