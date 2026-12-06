<?php

namespace HashtagCms\Core\Installer;

use Illuminate\Http\Request;

/**
 * The browser that opens /install first owns the install until it finishes.
 *
 * The first visit to /install on a site that is not installed gets a random claim token in a cookie; the server
 * keeps only its SHA-256 hash, with the time it was last used, in a file under storage/app (the database tables may
 * not exist yet). Every installer step must carry that cookie, so someone who opens /install later cannot finish
 * first. A claim nobody uses for "hashtagcms.installer.claim_minutes" (30 by default) lapses and the next visitor
 * gets it; "php artisan cms:install-unlock" removes it at once. The Java edition works the same way.
 */
class InstallClaim
{
    public const COOKIE = 'htcms_install_claim';

    public const IN_PROGRESS = 'An installation is already in progress in another browser. '
        . 'Finish it there, wait until it has been idle for a while, or run "php artisan cms:install-unlock" on the server.';

    public function __construct(private ?string $file = null, private ?int $minutes = null)
    {
    }

    public static function make(): self
    {
        return new self(storage_path('app/hashtagcms-install.claim'),
            (int) config('hashtagcms.installer.claim_minutes', 30));
    }

    public function file(): string
    {
        return $this->file;
    }

    /**
     * Whether the request carries the live claim. A request that does refreshes the claim's time.
     */
    public function owns(Request $request): bool
    {
        $token = (string) $request->cookie(self::COOKIE, '');
        if ($token === '') {
            return false;
        }

        return $this->locked(function (?array $claim) use ($token) {
            if ($claim === null || $this->expired($claim) || !hash_equals($claim['hash'], hash('sha256', $token))) {
                return [false, $claim];
            }
            $claim['at'] = time();

            return [true, $claim];
        });
    }

    /**
     * Gives the request the claim when nobody holds a live one. Returns the new token, or null when another
     * browser holds it.
     */
    public function take(): ?string
    {
        return $this->locked(function (?array $claim) {
            if ($claim !== null && !$this->expired($claim)) {
                return [null, $claim];
            }
            $token = bin2hex(random_bytes(32));

            return [$token, ['hash' => hash('sha256', $token), 'at' => time()]];
        });
    }

    /** Removes the claim (after the install, or from cms:install-unlock). */
    public function release(): bool
    {
        return is_file($this->file) && @unlink($this->file);
    }

    private function expired(array $claim): bool
    {
        return (int) ($claim['at'] ?? 0) < time() - max(1, $this->minutes) * 60;
    }

    /**
     * Runs $work on the stored claim under an exclusive file lock, so two browsers cannot both take it.
     * $work returns [result, claim to store].
     */
    private function locked(callable $work): mixed
    {
        $dir = dirname($this->file);
        if (!is_dir($dir)) {
            @mkdir($dir, 0775, true);
        }
        $handle = fopen($this->file, 'c+');
        if ($handle === false) {
            throw new \RuntimeException('Cannot write the install claim file ' . $this->file);
        }
        try {
            flock($handle, LOCK_EX);
            $raw = stream_get_contents($handle);
            $claim = $raw ? json_decode($raw, true) : null;
            $claim = is_array($claim) && isset($claim['hash']) ? $claim : null;
            [$result, $store] = $work($claim);
            if ($store !== $claim) {
                ftruncate($handle, 0);
                rewind($handle);
                fwrite($handle, json_encode($store));
                fflush($handle);
            }

            return $result;
        } finally {
            flock($handle, LOCK_UN);
            fclose($handle);
        }
    }
}
