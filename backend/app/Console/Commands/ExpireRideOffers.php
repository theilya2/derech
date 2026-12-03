<?php

namespace App\Console\Commands;

use App\Services\Dispatch\Dispatcher;
use Illuminate\Console\Command;

class ExpireRideOffers extends Command
{
    protected $signature = 'rides:expire-offers';

    protected $description = 'Move unanswered ride offers to the next nearest driver';

    public function handle(Dispatcher $dispatcher): int
    {
        $count = $dispatcher->expireOffers();
        if ($count) {
            $this->info("Expired {$count} offer(s).");
        }

        return self::SUCCESS;
    }
}
