<?php

namespace App\Services\Geo;

final readonly class Point
{
    public function __construct(public float $lat, public float $lng) {}

    /** Great-circle distance in meters. */
    public function distanceTo(Point $other): float
    {
        $r = 6371000;
        $dLat = deg2rad($other->lat - $this->lat);
        $dLng = deg2rad($other->lng - $this->lng);
        $a = sin($dLat / 2) ** 2
            + cos(deg2rad($this->lat)) * cos(deg2rad($other->lat)) * sin($dLng / 2) ** 2;

        return 2 * $r * asin(min(1, sqrt($a)));
    }
}
