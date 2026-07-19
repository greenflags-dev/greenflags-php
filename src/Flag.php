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

    /**
     * @param array{percentage: int}|null $rollout
     * @param list<array{name: string, weight: int, value: mixed}>|null $variants
     */
    public function __construct(
        public readonly string $key,
        public readonly string $type,
        public readonly mixed $value,
        public readonly ?Geofence $geofence = null,
        public readonly ?array $rollout = null,
        public readonly ?array $variants = null,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        $geofence = null;
        if (isset($data['geofence']) && \is_array($data['geofence'])) {
            $geofence = Geofence::fromArray($data['geofence']);
        }

        $rollout = null;
        if (isset($data['rollout']) && \is_array($data['rollout'])) {
            $rollout = ['percentage' => (int) $data['rollout']['percentage']];
        }

        $variants = null;
        if (isset($data['variants']) && \is_array($data['variants'])) {
            $variants = [];
            foreach ($data['variants'] as $variant) {
                $variants[] = [
                    'name' => (string) $variant['name'],
                    'weight' => (int) $variant['weight'],
                    'value' => $variant['value'] ?? null,
                ];
            }
        }

        return new self(
            key: (string) $data['key'],
            type: (string) $data['type'],
            value: $data['value'] ?? null,
            geofence: $geofence,
            rollout: $rollout,
            variants: $variants,
        );
    }

    public function withValue(mixed $value): self
    {
        return new self($this->key, $this->type, $value, $this->geofence, $this->rollout, $this->variants);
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
        if ($this->rollout !== null) {
            $data['rollout'] = $this->rollout;
        }
        if ($this->variants !== null) {
            $data['variants'] = $this->variants;
        }

        return $data;
    }
}
