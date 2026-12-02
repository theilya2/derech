<?php

namespace App\Services\Geo;

/** Rough estimate from straight-line distance. Used when no maps key is set. */
class StraightLineEstimator implements RouteEstimator
{
    public function estimate(Point $from, Point $to): RouteEstimate
    {
        $meters = $from->distanceTo($to) * (float) config('rides.fallback.road_factor');
        $speedMs = (float) config('rides.fallback.avg_speed_kmh') * 1000 / 3600;

        return new RouteEstimate((int) round($meters), (int) round($meters / $speedMs));
    }
}
