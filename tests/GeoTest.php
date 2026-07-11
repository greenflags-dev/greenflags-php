<?php

declare(strict_types=1);

namespace GreenFlags\Tests;

use GreenFlags\Coordinates;
use GreenFlags\Geo;
use PHPUnit\Framework\TestCase;

final class GeoTest extends TestCase
{
    public function testSamePointIsZero(): void
    {
        $point = new Coordinates(19.4326, -99.1332);
        $this->assertEqualsWithDelta(0.0, Geo::haversineMeters($point, $point), 1e-6);
    }

    public function testParisLondonWithinOnePercent(): void
    {
        $paris = new Coordinates(48.8566, 2.3522);
        $london = new Coordinates(51.5074, -0.1278);
        $expected = 343550.0;
        $distance = Geo::haversineMeters($paris, $london);
        $this->assertLessThan(0.01, abs($distance - $expected) / $expected);
    }

    public function testAntimeridianIsSmall(): void
    {
        $a = new Coordinates(0.0, 179.9);
        $b = new Coordinates(0.0, -179.9);
        $distance = Geo::haversineMeters($a, $b);
        $this->assertGreaterThan(15000, $distance);
        $this->assertLessThan(30000, $distance);
    }

    public function testExactPoleIsZero(): void
    {
        $a = new Coordinates(90.0, 0.0);
        $b = new Coordinates(90.0, 137.0);
        $this->assertEqualsWithDelta(0.0, Geo::haversineMeters($a, $b), 1e-6);
    }
}
