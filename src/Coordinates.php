<?php

declare(strict_types=1);

namespace GreenFlags;

/** A geographic point in decimal degrees. */
final class Coordinates
{
    public function __construct(
        public readonly float $latitude,
        public readonly float $longitude,
    ) {
    }
}
