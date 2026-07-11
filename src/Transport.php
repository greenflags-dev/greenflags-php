<?php

declare(strict_types=1);

namespace GreenFlags;

/**
 * HTTP transport for GET /v1/flags. Internal.
 *
 * Zero dependencies: PHP streams from the standard library. An $httpGet
 * callable can be injected (tests, Guzzle, ...); it receives (string $url,
 * array $headers) and must return [int $status, string $body].
 */
final class Transport
{
    /**
     * @param callable(string, array<string, string>): array{int, string}|null $httpGet
     *
     * @return array<string, Flag>
     */
    public static function requestFlags(
        string $url,
        string $apiToken,
        ?callable $httpGet = null,
    ): array {
        $endpoint = rtrim(trim($url), '/') . '/v1/flags';
        $headers = ['authorization' => 'Bearer ' . $apiToken];
        $httpGet ??= self::defaultHttpGet(...);

        try {
            [$status, $rawBody] = $httpGet($endpoint, $headers);
        } catch (GreenFlagsException $err) {
            throw $err;
        } catch (\Throwable $err) {
            throw new GreenFlagsException('NETWORK_ERROR', $err->getMessage(), 0);
        }

        $body = json_decode($rawBody, associative: true);
        if (!\is_array($body)) {
            throw new GreenFlagsException('PARSE_ERROR', 'Invalid response from server', $status);
        }

        if ($status < 200 || $status >= 300) {
            throw new GreenFlagsException(
                \is_string($body['error'] ?? null) && $body['error'] !== '' ? $body['error'] : 'REQUEST_ERROR',
                \is_string($body['message'] ?? null) && $body['message'] !== '' ? $body['message'] : 'Request failed',
                $status,
            );
        }

        $flagsRaw = $body['data']['flags'] ?? null;
        if (!\is_array($flagsRaw)) {
            throw new GreenFlagsException('PARSE_ERROR', 'Invalid response from server', $status);
        }

        $result = [];
        foreach ($flagsRaw as $item) {
            if (\is_array($item)) {
                $flag = Flag::fromArray($item);
                $result[$flag->key] = $flag;
            }
        }

        return $result;
    }

    /**
     * @param array<string, string> $headers
     *
     * @return array{int, string}
     */
    private static function defaultHttpGet(string $url, array $headers): array
    {
        $headerLines = [];
        foreach ($headers as $name => $value) {
            $headerLines[] = $name . ': ' . $value;
        }

        $context = stream_context_create([
            'http' => [
                'method' => 'GET',
                'header' => implode("\r\n", $headerLines),
                'timeout' => 10,
                'ignore_errors' => true, // read the body of non-2xx responses
            ],
        ]);

        $body = @file_get_contents($url, false, $context);
        if ($body === false) {
            throw new GreenFlagsException('NETWORK_ERROR', 'Request failed', 0);
        }

        $status = 0;
        foreach ($http_response_header ?? [] as $line) {
            if (preg_match('#^HTTP/\S+\s+(\d{3})#', $line, $matches) === 1) {
                $status = (int) $matches[1];
            }
        }

        return [$status, $body];
    }
}
