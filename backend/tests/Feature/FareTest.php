<?php

namespace Tests\Feature;

use App\Models\Setting;
use App\Services\Geo\Point;
use App\Services\Geo\StraightLineEstimator;
use App\Services\Pricing\FareCalculator;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class FareTest extends TestCase
{
    use RefreshDatabase;

    public function test_fare_uses_tariff_and_rounds_up_to_whole_shekels(): void
    {
        // 1200 + 10km*300 + 20min*70 = 5600 agorot
        $this->assertSame(5600, app(FareCalculator::class)->calculate(10_000, 1200));
        // 1200 + 3.3km*300 + 7min*70 = 2680, rounded up to 2700, below minimum → 3000
        $this->assertSame(3000, app(FareCalculator::class)->calculate(3300, 420));
        // 1200 + 11.005km*300 = 4501.5, rounded up to 4600
        $this->assertSame(4600, app(FareCalculator::class)->calculate(11_005, 0));
    }

    public function test_admin_can_override_tariff(): void
    {
        Setting::put('fare', ['base' => 0, 'per_km' => 100, 'per_minute' => 0, 'minimum' => 0]);

        $this->assertSame(1000, app(FareCalculator::class)->calculate(10_000, 600));
    }

    public function test_straight_line_estimate_tel_aviv_to_jerusalem(): void
    {
        $route = (new StraightLineEstimator)->estimate(new Point(32.0853, 34.7818), new Point(31.7683, 35.2137));

        // ~54km straight line × 1.3 road factor ≈ 70km
        $this->assertEqualsWithDelta(70_000, $route->distanceM, 3_000);
        $this->assertGreaterThan(0, $route->durationS);
    }
}
