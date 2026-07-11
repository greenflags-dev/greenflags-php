<?php

declare(strict_types=1);

namespace GreenFlags\Tests;

use GreenFlags\Cache\InMemoryCache;
use GreenFlags\Client;
use GreenFlags\Coordinates;
use GreenFlags\GreenFlagsException;
use PHPUnit\Framework\TestCase;

final class ClientTest extends TestCase
{
    /**
     * @param list<array<string, mixed>> $flags
     *
     * @return array{callable(string, array<string, string>): array{int, string}, \ArrayObject<int, array{string, array<string, string>}>}
     */
    private function flagsServer(array $flags): array
    {
        $calls = new \ArrayObject();
        $body = json_encode(['success' => true, 'data' => ['flags' => $flags]], \JSON_THROW_ON_ERROR);
        $httpGet = static function (string $url, array $headers) use ($calls, $body): array {
            $calls->append([$url, $headers]);

            return [200, $body];
        };

        return [$httpGet, $calls];
    }

    public function testRefreshAndReads(): void
    {
        [$httpGet, $calls] = $this->flagsServer([
            ['key' => 'on', 'type' => 'boolean', 'value' => true],
            ['key' => 'banner', 'type' => 'string', 'value' => 'hello'],
        ]);

        $client = new Client(
            url: 'https://app.greenflags.dev/',
            apiToken: 'gf_test',
            httpGet: $httpGet,
        );
        $client->refresh();

        [$url, $headers] = $calls[0];
        $this->assertSame('https://app.greenflags.dev/v1/flags', $url);
        $this->assertSame('Bearer gf_test', $headers['authorization']);

        $this->assertTrue($client->isEnabled('on'));
        $this->assertSame('hello', $client->getFlag('banner'));
        $this->assertSame(42, $client->getFlag('missing', 42));
        $this->assertFalse($client->isEnabled('missing'));
        $this->assertCount(2, $client->getAllFlags());
    }

    public function testErrorEnvelopeMapsToException(): void
    {
        $client = new Client(
            url: 'https://app.greenflags.dev',
            apiToken: 'bad',
            httpGet: static fn (): array => [401, json_encode([
                'success' => false,
                'error' => 'INVALID_TOKEN',
                'message' => 'Invalid API token.',
            ], \JSON_THROW_ON_ERROR)],
        );

        try {
            $client->refresh();
            $this->fail('expected GreenFlagsException');
        } catch (GreenFlagsException $err) {
            $this->assertSame('INVALID_TOKEN', $err->errorCode);
            $this->assertSame(401, $err->status);
        }
    }

    public function testNetworkAndParseErrors(): void
    {
        $network = new Client(
            url: 'https://app.greenflags.dev',
            apiToken: 'gf',
            httpGet: static function (): array {
                throw new \RuntimeException('connection refused');
            },
        );
        try {
            $network->refresh();
            $this->fail('expected GreenFlagsException');
        } catch (GreenFlagsException $err) {
            $this->assertSame('NETWORK_ERROR', $err->errorCode);
            $this->assertSame(0, $err->status);
        }

        $parse = new Client(
            url: 'https://app.greenflags.dev',
            apiToken: 'gf',
            httpGet: static fn (): array => [200, '<html>oops</html>'],
        );
        try {
            $parse->refresh();
            $this->fail('expected GreenFlagsException');
        } catch (GreenFlagsException $err) {
            $this->assertSame('PARSE_ERROR', $err->errorCode);
        }
    }

    public function testFailedRefreshKeepsPreviousSnapshot(): void
    {
        $fail = false;
        $httpGet = static function () use (&$fail): array {
            if ($fail) {
                return [429, json_encode([
                    'success' => false, 'error' => 'QUOTA_EXCEEDED', 'message' => 'Quota.',
                ], \JSON_THROW_ON_ERROR)];
            }

            return [200, json_encode([
                'success' => true,
                'data' => ['flags' => [['key' => 'on', 'type' => 'boolean', 'value' => true]]],
            ], \JSON_THROW_ON_ERROR)];
        };

        $client = new Client(url: 'https://x.test', apiToken: 'gf', httpGet: $httpGet);
        $client->refresh();
        $this->assertTrue($client->isEnabled('on'));

        $fail = true;
        try {
            $client->refresh();
            $this->fail('expected GreenFlagsException');
        } catch (GreenFlagsException) {
        }
        $this->assertTrue($client->isEnabled('on'));
    }

    public function testGeofenceEvaluation(): void
    {
        [$httpGet] = $this->flagsServer([
            [
                'key' => 'geo-bool', 'type' => 'boolean', 'value' => true,
                'geofence' => ['latitude' => 19.4326, 'longitude' => -99.1332, 'radiusMeters' => 1000],
            ],
            [
                'key' => 'geo-string', 'type' => 'string', 'value' => 'promo',
                'geofence' => ['latitude' => 19.4326, 'longitude' => -99.1332, 'radiusMeters' => 1000],
            ],
        ]);

        $client = new Client(url: 'https://x.test', apiToken: 'gf', httpGet: $httpGet);
        $client->refresh();

        // No coordinates: geofence ignored.
        $this->assertTrue($client->isEnabled('geo-bool'));

        // Inside the radius.
        $client->setCoordinates(new Coordinates(19.4327, -99.1333));
        $this->assertTrue($client->isEnabled('geo-bool'));
        $this->assertSame('promo', $client->getFlag('geo-string'));

        // Outside (Monterrey, ~700km away).
        $client->setCoordinates(new Coordinates(25.6866, -100.3161));
        $this->assertFalse($client->isEnabled('geo-bool'));
        $this->assertNull($client->getFlag('geo-string'));

        // Clearing restores un-geofenced evaluation.
        $client->setCoordinates(null);
        $this->assertTrue($client->isEnabled('geo-bool'));
    }

    public function testSyncServesFromCacheWithoutNetwork(): void
    {
        [$httpGet, $calls] = $this->flagsServer([
            ['key' => 'on', 'type' => 'boolean', 'value' => true],
        ]);
        $cache = new InMemoryCache();

        // First client: cache miss -> 1 network call, snapshot stored.
        $first = new Client(url: 'https://x.test', apiToken: 'gf', cache: $cache, httpGet: $httpGet);
        $first->sync(60);
        $this->assertTrue($first->isEnabled('on'));
        $this->assertCount(1, $calls);

        // Second client (fresh request in PHP-FPM terms): cache hit -> 0 calls.
        $second = new Client(url: 'https://x.test', apiToken: 'gf', cache: $cache, httpGet: $httpGet);
        $second->sync(60);
        $this->assertTrue($second->isEnabled('on'));
        $this->assertCount(1, $calls);
    }

    public function testSyncRefreshesWhenCacheExpired(): void
    {
        [$httpGet, $calls] = $this->flagsServer([
            ['key' => 'on', 'type' => 'boolean', 'value' => true],
        ]);
        $cache = new InMemoryCache();

        $client = new Client(url: 'https://x.test', apiToken: 'gf', cache: $cache, httpGet: $httpGet);
        $client->sync(0); // TTL 0: stored entry expires immediately
        $this->assertCount(1, $calls);

        $again = new Client(url: 'https://x.test', apiToken: 'gf', cache: $cache, httpGet: $httpGet);
        $again->sync(0);
        $this->assertCount(2, $calls);
        $this->assertTrue($again->isEnabled('on'));
    }
}
