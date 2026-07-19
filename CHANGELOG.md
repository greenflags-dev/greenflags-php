# Changelog

Format based on [Keep a Changelog](https://keepachangelog.com/). Versioning: [SemVer](https://semver.org/) (while in `0.x`, a MINOR release may include breaking changes; strict semver applies from `1.0.0` onward).

## [0.3.0] - 2026-07-18

### Added
- Percentage rollout and multivariate evaluation with per-call user identity: `getFlagForUser($key, $user)` and `isEnabledForUser($key, $user)` resolve `rollout`/`variants` rules for a specific end user (server processes serve many users, so identity is per call — there is no setUser). Chain: geofence → variants → rollout, per `docs/rollout-hash-spec.md`; conformance locked by `sdks/rollout-test-vectors.json`.
- `Rollout` class (`bucket`/`isIncluded`/`assignVariant`; variant names sorted with `strcmp`, i.e. UTF-8 byte order; FNV multiply masked `& 0xFFFFFFFF` per spec).
- `Flag` gains `rollout`/`variants` fields; no-user reads (`getFlag`) pass raw config through unchanged (fail-open).

## [0.2.0] - 2026-07-11

### Added
- `Geo::distanceMeters(Coordinates $a, Coordinates $b): float` — public API. Returns the great-circle distance in meters between two `Coordinates`, the same haversine calculation the SDK runs internally for geofence evaluation. Lets consumers show the live distance to a geofence without reimplementing it. No behavior change to flag evaluation.

## [0.1.0] - 2026-07-10

### Added
- Initial release, mirroring `@greenflags/client` 0.2.x semantics in pure PHP (8.1+, zero dependencies).
- `Client` with `sync` (cache-first, billing-safe for PHP-FPM), `refresh`, `getSnapshot`, `getAllFlags`, `getFlag` (with default), `isEnabled`, `setCoordinates`.
- `SnapshotCacheInterface` + `ApcuCache` (shared across FPM workers) and `InMemoryCache` (Octane/workers/tests) so request-scoped PHP pays at most one billable read per TTL per cache.
- Client-side geofence evaluation (haversine): outside the radius a `boolean` flag evaluates to `false`, other types to `null`. Every read path goes through evaluation.
- Typed `GreenFlagsException` with API `errorCode`, message and HTTP `status` (`NETWORK_ERROR`/`PARSE_ERROR` client-side).
- Injectable `httpGet` transport (default: PHP streams), auth via `Authorization: Bearer` against `GET /v1/flags`.
