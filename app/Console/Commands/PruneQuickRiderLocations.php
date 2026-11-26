<?php

namespace App\Console\Commands;

use App\Services\New\QuickDelivery\Rider\RiderLocationService;
use Illuminate\Console\Command;

class PruneQuickRiderLocations extends Command
{
    protected $signature = 'quick:prune-rider-locations';

    protected $description = 'Delete rider GPS points older than the retention period';

    public function handle(RiderLocationService $locationService): int
    {
        $deleted = $locationService->deleteOlderThan((int) config('quick_delivery.rider_location_retention_days', 7));

        $this->info("Deleted {$deleted} rider location point(s).");

        return self::SUCCESS;
    }
}
