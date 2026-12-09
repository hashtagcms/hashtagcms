<?php

namespace HashtagCms\Queue;

use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Config;

/**
 * How a long copy (Site Cloner, language copy) runs: on the queue, or right now in the request.
 *
 * The choice is "auto" (default), "queue" or "now": hashtagcms.copy_run_mode (HASHTAGCMS_COPY_RUN_MODE), and each admin
 * can change it on the copy screens (admin-ui-kit's run-mode choice sends runMode with the copy; kept in their session). "auto" and "queue" use the queue only when it can run the
 * job: QUEUE_CONNECTION is a real queue (database, redis, ...) AND a queue worker has been seen lately. Otherwise the
 * copy runs right now, so nothing waits forever on an install that never starts `php artisan queue:work`.
 *
 * Workers are seen through a heartbeat: every running `queue:work` loop (and every job it starts) writes the time to
 * the cache (see recordHeartbeat, registered in the service provider).
 */
class RunMode
{
    public const AUTO = 'auto';
    public const QUEUE = 'queue';
    public const NOW = 'now';

    public const MODES = [self::AUTO, self::QUEUE, self::NOW];

    private const SESSION_KEY = 'htcms_copy_run_mode';

    /** A worker counts as running when it was seen this recently (it loops every few seconds when idle). */
    public const HEARTBEAT_SECONDS = 90;

    /**
     * The admin's choice: runMode sent with the copy request (the copy screens send it, and it is remembered in the
     * session as that admin's default), else the session, else the configured default.
     */
    public static function chosen(): string
    {
        $mode = null;
        try {
            $sent = request()->input('runMode');
            if (is_string($sent) && in_array($sent, self::MODES, true)) {
                session([self::SESSION_KEY => $sent]);

                return $sent;
            }
            $mode = session(self::SESSION_KEY);
        } catch (\Throwable) {
            // no request or session (console, queue worker)
        }
        $mode = $mode ?: Config::get('hashtagcms.copy_run_mode', self::AUTO);

        return in_array($mode, self::MODES, true) ? $mode : self::AUTO;
    }

    public static function choose(string $mode): string
    {
        $mode = in_array($mode, self::MODES, true) ? $mode : self::AUTO;
        session([self::SESSION_KEY => $mode]);

        return $mode;
    }

    public static function connection(): string
    {
        return (string) Config::get('queue.default', 'sync');
    }

    /** QUEUE_CONNECTION points at a real queue (not sync / null). */
    public static function realQueue(?string $connection = null): bool
    {
        $connection = $connection ?? self::connection();
        if ($connection === 'sync') {
            return false;
        }
        $driver = Config::get("queue.connections.{$connection}.driver");

        return in_array($driver, ['redis', 'database', 'beanstalkd', 'sqs', 'iron'], true);
    }

    private static function heartbeatKey(string $connection): string
    {
        return 'htcms_queue_worker_seen_'.$connection;
    }

    /** Called from the worker (Looping / JobProcessing events). */
    public static function recordHeartbeat(?string $connection = null): void
    {
        try {
            Cache::put(self::heartbeatKey($connection ?? self::connection()), time(), now()->addHours(2));
        } catch (\Throwable) {
            // the heartbeat is a hint; never break the worker over it
        }
    }

    /** Seconds since a worker on this connection was last seen, or null when never. */
    public static function workerLastSeen(?string $connection = null): ?int
    {
        try {
            $seen = Cache::get(self::heartbeatKey($connection ?? self::connection()));
        } catch (\Throwable) {
            return null;
        }

        return is_numeric($seen) ? max(0, time() - (int) $seen) : null;
    }

    public static function workerRunning(?string $connection = null): bool
    {
        $ago = self::workerLastSeen($connection);

        return $ago !== null && $ago <= self::HEARTBEAT_SECONDS;
    }

    /**
     * What will actually happen for a copy started now.
     *
     * @return array{mode: string, chosen: string, reason: ?string}
     */
    public static function resolve(?string $chosen = null): array
    {
        $chosen = in_array($chosen, self::MODES, true) ? $chosen : self::chosen();

        if ($chosen === self::NOW) {
            return ['mode' => self::NOW, 'chosen' => $chosen, 'reason' => null];
        }
        if (! self::realQueue()) {
            return ['mode' => self::NOW, 'chosen' => $chosen, 'reason' => 'QUEUE_CONNECTION is "'.self::connection().'" (no queue), so it ran right now.'];
        }
        if (! self::workerRunning()) {
            return ['mode' => self::NOW, 'chosen' => $chosen, 'reason' => 'No queue worker is running (php artisan queue:work), so it ran right now.'];
        }

        return ['mode' => self::QUEUE, 'chosen' => $chosen, 'reason' => null];
    }

    /** For the copy screens: the choice and what the queue looks like. */
    public static function info(): array
    {
        $connection = self::connection();
        $real = self::realQueue($connection);
        $ago = $real ? self::workerLastSeen($connection) : null;

        return [
            'chosen' => self::chosen(),
            'connection' => $connection,
            'real_queue' => $real,
            'worker_running' => $real && self::workerRunning($connection),
            'worker_last_seen' => $ago,
            'resolved' => self::resolve()['mode'],
        ];
    }
}
