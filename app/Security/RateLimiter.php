<?php

declare(strict_types=1);

namespace DedicatedCart\Security;

/**
 * File-backed fixed-window rate limiter. Keyed per IP + bucket name so
 * sensitive endpoints (login, register, password reset, payment callbacks)
 * can be throttled independently.
 */
final class RateLimiter
{
    public function __construct(
        private string $storageDir,
        private int $maxAttempts,
        private int $windowSeconds
    ) {
        if (!is_dir($this->storageDir)) {
            @mkdir($this->storageDir, 0775, true);
        }
    }

    /**
     * Returns true when the action is allowed (and records the hit), false
     * when the caller has exceeded the limit for the current window.
     */
    public function attempt(string $bucket, string $identifier, ?int $maxAttempts = null, ?int $window = null): bool
    {
        $max = $maxAttempts ?? $this->maxAttempts;
        $window = $window ?? $this->windowSeconds;

        $file = $this->path($bucket, $identifier);
        $now = time();

        $data = ['count' => 0, 'reset' => $now + $window];
        $fh = fopen($file, 'c+');
        if ($fh === false) {
            // Fail open rather than block legitimate users on FS errors.
            return true;
        }

        flock($fh, LOCK_EX);
        $contents = stream_get_contents($fh) ?: '';
        $decoded = json_decode($contents, true);
        if (is_array($decoded) && isset($decoded['reset']) && $decoded['reset'] > $now) {
            $data = $decoded;
        }

        $allowed = $data['count'] < $max;
        if ($allowed) {
            $data['count']++;
        }

        ftruncate($fh, 0);
        rewind($fh);
        fwrite($fh, (string) json_encode($data));
        flock($fh, LOCK_UN);
        fclose($fh);

        return $allowed;
    }

    public function remaining(string $bucket, string $identifier, ?int $maxAttempts = null): int
    {
        $max = $maxAttempts ?? $this->maxAttempts;
        $file = $this->path($bucket, $identifier);
        if (!is_file($file)) {
            return $max;
        }
        $data = json_decode((string) file_get_contents($file), true);
        if (!is_array($data) || ($data['reset'] ?? 0) <= time()) {
            return $max;
        }
        return max(0, $max - (int) ($data['count'] ?? 0));
    }

    public function clear(string $bucket, string $identifier): void
    {
        $file = $this->path($bucket, $identifier);
        if (is_file($file)) {
            @unlink($file);
        }
    }

    private function path(string $bucket, string $identifier): string
    {
        $key = preg_replace('/[^a-z0-9_]/i', '_', $bucket . '_' . $identifier);
        return $this->storageDir . '/rl_' . hash('sha256', (string) $key) . '.json';
    }
}
