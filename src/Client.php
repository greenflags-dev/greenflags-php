<?php

declare(strict_types=1);

namespace GreenFlags;

use GreenFlags\Cache\SnapshotCacheInterface;

/**
 * Client for the GreenFlags read API.
 *
 *     $flags = new Client(url: 'https://app.greenflags.dev', apiToken: 'gf_...');
 *     $flags->sync(60);
 *     if ($flags->isEnabled('new-checkout')) { ... }
 *
 * Every read path goes through geofence evaluation — the raw cached snapshot
 * is never exposed.
 */
final class Client
{
    /** @var array<string, Flag> */
    private array $snapshot = [];

    /** @var callable(string, array<string, string>): array{int, string}|null */
    private $httpGet;

    public function __construct(
        private readonly string $url,
        private readonly string $apiToken,
        private ?Coordinates $coordinates = null,
        private readonly ?SnapshotCacheInterface $cache = null,
        ?callable $httpGet = null,
    ) {
        $this->httpGet = $httpGet;
    }

    /**
     * Billing-safe load for request-scoped PHP: serves the snapshot from the
     * cache when fresh, and only hits the network (1 billable read) when the
     * cache is empty or expired — at most one read per $ttlSeconds per cache.
     *
     * Fail-open: when the cache is stale AND the network fails, the stale
     * cache is NOT used (it already expired) but the exception propagates
     * only if there is nothing at all to serve; with an in-memory snapshot
     * already loaded, sync() keeps it.
     *
     * Without a cache configured, sync() behaves like refresh().
     */
    public function sync(int $ttlSeconds = 60): void
    {
        if ($this->cache !== null) {
            $cached = $this->cache->get();
            if ($cached !== null) {
                $restored = $this->decodeSnapshot($cached);
                if ($restored !== null) {
                    $this->snapshot = $restored;

                    return;
                }
            }
        }

        try {
            $this->refresh($ttlSeconds);
        } catch (GreenFlagsException $err) {
            if ($this->snapshot === []) {
                throw $err;
            }
            // Keep serving the in-memory snapshot (long-running runtimes).
        }
    }

    /**
     * Forces one billable request (GET /v1/flags), replaces the snapshot and
     * stores it in the cache (when configured). Throws GreenFlagsException
     * on failure; the previous snapshot is kept.
     */
    public function refresh(int $cacheTtlSeconds = 60): void
    {
        $this->snapshot = Transport::requestFlags($this->url, $this->apiToken, $this->httpGet);

        if ($this->cache !== null) {
            $raw = [];
            foreach ($this->snapshot as $flag) {
                $raw[] = $flag->toArray();
            }
            try {
                $this->cache->set(json_encode($raw, \JSON_THROW_ON_ERROR), $cacheTtlSeconds);
            } catch (\Throwable) {
                // Persistence is best-effort; never fail a refresh over it.
            }
        }
    }

    /** @return array<string, Flag> Evaluated snapshot, keyed by flag key. */
    public function getSnapshot(): array
    {
        $evaluated = [];
        foreach ($this->snapshot as $key => $flag) {
            $evaluated[$key] = $this->evaluate($flag);
        }

        return $evaluated;
    }

    /** @return list<Flag> All evaluated flags. */
    public function getAllFlags(): array
    {
        return array_values($this->getSnapshot());
    }

    /**
     * Evaluated value of $key, or $default when the flag does not exist.
     * Never throws for missing flags — fail-open by design.
     */
    public function getFlag(string $key, mixed $default = null): mixed
    {
        $flag = $this->snapshot[$key] ?? null;
        if ($flag === null) {
            return $default;
        }

        return $this->evaluate($flag)->value;
    }

    /** True only when $key exists and currently evaluates to true. */
    public function isEnabled(string $key): bool
    {
        return $this->getFlag($key) === true;
    }

    /**
     * The evaluated value of $key for a specific end user, resolving
     * percentage rollout and variants with the given user key (see
     * docs/rollout-hash-spec.md). Server processes serve many users, so
     * identity is per call. Chain: geofence -> variants -> rollout.
     */
    public function getFlagForUser(string $key, string $user, mixed $default = null): mixed
    {
        $flag = $this->snapshot[$key] ?? null;
        if ($flag === null) {
            return $default;
        }

        return $this->evaluateForUser($flag, $user)->value;
    }

    /** True only when $key exists and evaluates to true for $user. */
    public function isEnabledForUser(string $key, string $user): bool
    {
        return $this->getFlagForUser($key, $user) === true;
    }

    /**
     * Sets (or clears with null) the end-user location used for geofence
     * evaluation. No network request is made.
     */
    public function setCoordinates(?Coordinates $coordinates): void
    {
        $this->coordinates = $coordinates;
    }

    /** @return array<string, Flag>|null */
    private function decodeSnapshot(string $json): ?array
    {
        $decoded = json_decode($json, associative: true);
        if (!\is_array($decoded)) {
            return null;
        }

        $restored = [];
        foreach ($decoded as $item) {
            if (\is_array($item) && isset($item['key'], $item['type'])) {
                $flag = Flag::fromArray($item);
                $restored[$flag->key] = $flag;
            }
        }

        return $restored;
    }

    private function evaluate(Flag $flag): Flag
    {
        if ($this->coordinates === null || $flag->geofence === null) {
            return $flag;
        }

        $center = new Coordinates($flag->geofence->latitude, $flag->geofence->longitude);
        $outside = Geo::distanceMeters($this->coordinates, $center) > $flag->geofence->radiusMeters;
        if (!$outside) {
            return $flag;
        }

        return $flag->withValue($flag->type === Flag::TYPE_BOOLEAN ? false : null);
    }

    private function offValue(Flag $flag): Flag
    {
        return $flag->withValue($flag->type === Flag::TYPE_BOOLEAN ? false : null);
    }

    private function evaluateForUser(Flag $flag, string $user): Flag
    {
        if ($this->coordinates !== null && $flag->geofence !== null) {
            $center = new Coordinates($flag->geofence->latitude, $flag->geofence->longitude);
            if (Geo::distanceMeters($this->coordinates, $center) > $flag->geofence->radiusMeters) {
                return $this->offValue($flag);
            }
        }

        if ($flag->variants !== null && $flag->variants !== []) {
            $weighted = [];
            foreach ($flag->variants as $variant) {
                $weighted[] = ['name' => $variant['name'], 'weight' => $variant['weight']];
            }
            $assigned = Rollout::assignVariant($flag->key, $user, $weighted);
            if ($assigned === null) {
                return $flag; // beyond total weight -> base value
            }
            foreach ($flag->variants as $variant) {
                if ($variant['name'] === $assigned) {
                    return $flag->withValue($variant['value']);
                }
            }

            return $flag;
        }

        if ($flag->rollout !== null && !Rollout::isIncluded($flag->key, $user, $flag->rollout['percentage'])) {
            return $this->offValue($flag);
        }

        return $flag;
    }
}
