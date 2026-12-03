<?php

namespace App\Services\Geo;

interface RouteEstimator
{
    public function estimate(Point $from, Point $to): RouteEstimate;
}
