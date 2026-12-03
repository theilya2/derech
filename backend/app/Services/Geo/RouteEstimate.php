<?php

namespace App\Services\Geo;

final readonly class RouteEstimate
{
    public function __construct(public int $distanceM, public int $durationS) {}
}
