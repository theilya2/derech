<?php

namespace App\Services\Pricing;

use App\Models\Setting;
use App\Services\Geo\RouteEstimate;

/** Fares in agorot. Admin can override the tariff through the `fare` setting. */
class FareCalculator
{
    public function estimate(RouteEstimate $route): int
    {
        return $this->calculate($route->distanceM, $route->durationS);
    }

    public function calculate(int $distanceM, int $durationS): int
    {
        $t = array_merge(config('rides.fare'), (array) Setting::get('fare', []));

        $fare = $t['base']
            + $t['per_km'] * ($distanceM / 1000)
            + $t['per_minute'] * ($durationS / 60);

        $fare = max($fare, $t['minimum']);
        $round = max(1, (int) $t['round_to']);

        return (int) (ceil($fare / $round) * $round);
    }
}
