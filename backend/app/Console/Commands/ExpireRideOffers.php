<?php

namespace App\Console\Commands;

use App\Services\Bidding\Bidding;
use App\Services\Dispatch\Dispatcher;
use App\Services\Rides\DriverBreach;
use Illuminate\Console\Command;

class ExpireRideOffers extends Command
{
    protected $signature = 'rides:expire-offers';

    protected $description = 'Ride timers: expire offers and price rounds, start booked rides, catch late drivers';

    public function handle(Dispatcher $dispatcher, Bidding $bidding, DriverBreach $breach): int
    {
        $count = $dispatcher->expireOffers() + $bidding->expire();
        $started = $breach->startScheduled();
        $late = $breach->sweepLate();
        if ($count || $started || $late) {
            $this->info("Expired {$count}, started {$started}, late {$late}.");
        }

        return self::SUCCESS;
    }
}
