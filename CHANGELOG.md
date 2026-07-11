# Changelog

Format based on [Keep a Changelog](https://keepachangelog.com/). Versioning: [SemVer](https://semver.org/) (while in `0.x`, a MINOR release may include breaking changes; strict semver applies from `1.0.0` onward).

## [0.1.0] - 2026-07-10

### Added
- Initial release, mirroring `@greenflags/client` 0.2.x semantics in pure PHP (8.1+, zero dependencies).
- `Client` with `sync` (cache-first, billing-safe for PHP-FPM), `refresh`, `getSnapshot`, `getAllFlags`, `getFlag` (with default), `isEnabled`, `setCoordinates`.
- `SnapshotCacheInterface` + `ApcuCache` (shared across FPM workers) and `InMemoryCache` (Octane/workers/tests) so request-scoped PHP pays at most one billable read per TTL per cache.
- Client-side geofence evaluation (haversine): outside the radius a `boolean` flag evaluates to `false`, other types to `null`. Every read path goes through evaluation.
- Typed `GreenFlagsException` with API `errorCode`, message and HTTP `status` (`NETWORK_ERROR`/`PARSE_ERROR` client-side).
- Injectable `httpGet` transport (default: PHP streams), auth via `Authorization: Bearer` against `GET /v1/flags`.
