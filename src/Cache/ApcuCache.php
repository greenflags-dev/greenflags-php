<?php

declare(strict_types=1);

namespace GreenFlags\Cache;

/**
 * APCu-backed cache: shared across all PHP-FPM workers on the same server —
 * the simplest billing-safe option for classic PHP deployments (requires the
 * apcu extension).
 */
final class ApcuCache implements SnapshotCacheInterface
{
    public function __construct(
        private readonly string $key = 'greenflags.snapshot',
    ) {
        if (!\function_exists('apcu_fetch')) {
            throw new \RuntimeException('The apcu extension is not available.');
        }
    }

    public function get(): ?string
    {
        $value = apcu_fetch($this->key, $success);

        return $success && \is_string($value) ? $value : null;
    }

    public function set(string $snapshotJson, int $ttlSeconds): void
    {
        apcu_store($this->key, $snapshotJson, $ttlSeconds);
    }
}
