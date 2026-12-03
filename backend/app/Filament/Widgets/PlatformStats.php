<?php

namespace App\Filament\Widgets;

use App\Enums\Labels;
use App\Models\Driver;
use App\Models\Ride;
use Filament\Widgets\StatsOverviewWidget;
use Filament\Widgets\StatsOverviewWidget\Stat;

class PlatformStats extends StatsOverviewWidget
{
    protected ?string $pollingInterval = '15s';

    protected function getStats(): array
    {
        $today = now('Asia/Jerusalem')->startOfDay();
        $completedToday = Ride::where('status', 'completed')->where('completed_at', '>=', $today);

        return [
            Stat::make('נסיעות פעילות עכשיו', Ride::whereIn('status', Ride::ACTIVE_STATUSES)->count()),
            Stat::make('נהגים מחוברים', Driver::where('is_online', true)->where('status', 'approved')->count()),
            Stat::make('נסיעות שהסתיימו היום', (clone $completedToday)->count())
                ->description('הכנסות '.Labels::shekels((int) (clone $completedToday)->sum('final_fare'))),
            Stat::make('נהגים ממתינים לאישור', Driver::where('status', 'pending')->count())
                ->color('warning'),
        ];
    }
}
