<?php

declare(strict_types=1);

namespace GreenFlags;

/**
 * A feature flag as served by GET /v1/flags. $value holds bool, string,
 * int|float, array or null depending on $type (and geofence evaluation).
 */
final class Flag
{
    public const TYPE_BOOLEAN = 'boolean';
    public const TYPE_STRING = 'string';
    public const TYPE_NUMBER = 'number';
    public const TYPE_JSON = 'json';

    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly mixed $value,
        public readonly ?Geofence $geofence = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $geofence = null;
        if (isset($data['geofence']) && \is_array($data['geofence'])) {
            $geofence = Geofence::fromArray($data['geofence']);
        }

        return new self(
            key: (string) $data['key'],
            type: (string) $data['type'],
            value: $data['value'] ?? null,
            geofence: $geofence,
        );
    }

    public function withValue(mixed $value): self
    {
        return new self($this->key, $this->type, $value, $this->geofence);
    }

    /** @return array<string, mixed> */
    public function toArray(): array
    {
        $data = [
            'key' => $this->key,
            'type' => $this->type,
            'value' => $this->value,
        ];
        if ($this->geofence !== null) {
            $data['geofence'] = $this->geofence->toArray();
        }

        return $data;
    }
}
