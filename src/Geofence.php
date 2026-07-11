<?php

declare(strict_types=1);

namespace GreenFlags;

/**
 * Geographic scope of a flag value: inside the radius the flag keeps its
 * value, outside it evaluates to its off value.
 */
final class Geofence
{
    public function __construct(
        public readonly float $latitude,
        public readonly float $longitude,
        public readonly float $radiusMeters,
    ) {
    }

    /** @param array<string, mixed> $data */
    public static function fromArray(array $data): self
    {
        return new self(
            latitude: (float) $data['latitude'],
            longitude: (float) $data['longitude'],
            radiusMeters: (float) $data['radiusMeters'],
        );
    }

    /** @return array<string, float> */
    public function toArray(): array
    {
        return [
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'radiusMeters' => $this->radiusMeters,
        ];
    }
}
