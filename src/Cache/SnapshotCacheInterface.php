<?php

declare(strict_types=1);

namespace GreenFlags\Cache;

/**
 * Storage for the serialized snapshot BETWEEN requests. PHP-FPM tears the
 * process down after every request, so without a cache every request would
 * pay one billable read. Implementations only persist a JSON string with a
 * TTL: APCu, Redis, Memcached, Laravel's Cache — anything works.
 */
interface SnapshotCacheInterface
{
    /** Returns the stored snapshot JSON, or null when absent/expired. */
    public function get(): ?string;

    /** Stores the snapshot JSON for $ttlSeconds. */
    public function set(string $snapshotJson, int $ttlSeconds): void;
}
