<?php

namespace Modules\Wholesale\app\Console;

use Illuminate\Console\Command;
use Modules\Wholesale\app\Services\New\WarehousePickupService;

class ExpireWarehousePickups extends Command
{
    protected $signature = 'wholesale:expire-pickups';

    protected $description = 'Mark warehouse pickups whose hold period has passed as expired.';

    public function handle(WarehousePickupService $pickupService): int
    {
        $this->info('Expired '.$pickupService->expireOverdue().' warehouse pickup(s).');

        return self::SUCCESS;
    }
}
