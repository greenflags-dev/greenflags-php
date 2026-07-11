<?php

declare(strict_types=1);

namespace GreenFlags;

/**
 * Raised on network or API failures. $code mirrors the API error codes
 * (e.g. INVALID_TOKEN, QUOTA_EXCEEDED) plus the client-side NETWORK_ERROR
 * and PARSE_ERROR. $status is the HTTP status (0 for network failures).
 */
final class GreenFlagsException extends \RuntimeException
{
    public function __construct(
        public readonly string $errorCode,
        string $message,
        public readonly int $status,
    ) {
        parent::__construct(sprintf('%s (%d): %s', $errorCode, $status, $message));
    }
}
