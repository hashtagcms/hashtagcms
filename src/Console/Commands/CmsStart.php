<?php

namespace HashtagCms\Console\Commands;

use Illuminate\Console\Command;

/**
 * Starts Laravel's development server on the host and port in APP_URL, so the address in the browser is the one
 * HashtagCMS finds the site by.
 */
class CmsStart extends Command
{
    /** The port of `php artisan serve`, used when APP_URL has none (80 and 443 usually need root). */
    public const DEFAULT_PORT = 8000;

    protected $signature = 'cms:start';

    protected $description = '[#CMS]: Start the development server on the host and port in APP_URL';

    public function handle(): int
    {
        $appUrl = trim((string) config('app.url'));

        // "localhost:8000", without a scheme, is fine too.
        $url = str_contains($appUrl, '://') ? $appUrl : 'http://'.$appUrl;
        $parts = parse_url($url);

        if ($parts === false || empty($parts['host'])) {
            $this->error("APP_URL is empty or not a valid address: \"{$appUrl}\". Set it in .env, for example APP_URL=http://localhost:".self::DEFAULT_PORT);

            return self::FAILURE;
        }

        $host = $parts['host'];
        $port = $parts['port'] ?? self::DEFAULT_PORT;

        if (! isset($parts['port'])) {
            $this->warn("APP_URL ({$appUrl}) has no port, so port {$port} is used. Set APP_URL=http://{$host}:{$port} in .env so that links match.");
        }

        if (strtolower($parts['scheme'] ?? '') === 'https') {
            $this->warn("This server has no HTTPS. Open http://{$host}:{$port}");
        }

        // With a port given, serve does not move on to the next one when it is taken: the address would no longer be APP_URL.
        $status = $this->call('serve', ['--host' => $host, '--port' => $port]);

        if ($status !== self::SUCCESS) {
            $this->error("The server did not start on {$host}:{$port}. The port may be in use, or {$host} may not point to this computer. Change APP_URL in .env, or stop what uses the port.");
        }

        return $status;
    }
}
