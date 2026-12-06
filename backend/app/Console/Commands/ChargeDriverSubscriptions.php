<?php

namespace App\Console\Commands;

use App\Services\Billing\DriverBilling;
use Illuminate\Console\Command;

class ChargeDriverSubscriptions extends Command
{
    protected $signature = 'billing:subscriptions';

    protected $description = "Charge this month's driver subscription (does nothing while billing is off)";

    public function handle(DriverBilling $billing): int
    {
        $count = $billing->chargeSubscriptions();
        if ($count) {
            $this->info("Charged {$count} subscriptions.");
        }

        return self::SUCCESS;
    }
}
