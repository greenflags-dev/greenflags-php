<?php

declare(strict_types=1);

namespace GreenFlags;

/**
 * Great-circle (haversine) distance between two coordinates.
 *
 * This is the exact calculation the SDK runs internally to evaluate geofenced
 * flags, exposed so consumers can show the live distance to a geofence without
 * reimplementing it.
 */
final class Geo
{
    private const EARTH_RADIUS_METERS = 6371000;

    public static function distanceMeters(Coordinates $a, Coordinates $b): float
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
