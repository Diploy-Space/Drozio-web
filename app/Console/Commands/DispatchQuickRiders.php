<?php

namespace App\Console\Commands;

use App\Services\New\QuickDelivery\Rider\RiderDispatchService;
use Illuminate\Console\Command;

class DispatchQuickRiders extends Command
{
    protected $signature = 'quick:dispatch-riders';

    protected $description = 'Expire stale rider offers and offer waiting Quick orders to the nearest available rider';

    public function handle(RiderDispatchService $dispatchService): int
    {
        $result = $dispatchService->dispatchPending();

        $this->info("Expired {$result['expired']} offer(s), created {$result['offered']} offer(s).");

        return self::SUCCESS;
    }
}
