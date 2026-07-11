<?php

declare(strict_types=1);

namespace GreenFlags;

/**
 * Haversine distance — mirrors the JS/Dart/Python/Go SDK implementations
 * exactly. Internal, not part of the public surface.
 */
final class Geo
{
    private const EARTH_RADIUS_METERS = 6371000;

    public static function haversineMeters(Coordinates $a, Coordinates $b): float
    {
        $phi1 = deg2rad($a->latitude);
        $phi2 = deg2rad($b->latitude);
        $deltaPhi = deg2rad($b->latitude - $a->latitude);
        $deltaLambda = deg2rad($b->longitude - $a->longitude);

        $h = sin($deltaPhi / 2) ** 2
            + cos($phi1) * cos($phi2) * sin($deltaLambda / 2) ** 2;

        $c = 2 * atan2(sqrt($h), sqrt(1 - $h));

        return self::EARTH_RADIUS_METERS * $c;
    }
}
