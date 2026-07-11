<?php

declare(strict_types=1);

namespace GreenFlags\Cache;

/**
 * Per-process cache. Useful in long-running runtimes (Octane, queue workers,
 * CLI) and in tests. In classic PHP-FPM it only lives for one request — use
 * ApcuCache or a Redis/Laravel adapter there.
 */
final class InMemoryCache implements SnapshotCacheInterface
{
    private ?string $value = null;
    private float $expiresAt = 0.0;

    public function get(): ?string
    {
        if ($this->value === null || microtime(true) >= $this->expiresAt) {
            return null;
        }

        return $this->value;
    }

    public function set(string $snapshotJson, int $ttlSeconds): void
    {
        $this->value = $snapshotJson;
        $this->expiresAt = microtime(true) + $ttlSeconds;
    }
}
