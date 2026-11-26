<?php

namespace App\Console\Commands;

use App\Services\New\Creator\CommissionService;
use App\Services\New\Platform\FeatureFlagService;
use Illuminate\Console\Command;

class ProcessCreatorCommissions extends Command
{
    protected $signature = 'creator:process-commissions';

    protected $description = 'Accrue commissions for delivered attributed orders and reverse those that were cancelled or refunded';

    public function handle(CommissionService $commissionService, FeatureFlagService $featureFlagService): int
    {
        if (! $featureFlagService->isEnabled('creator_commerce')) {
            $this->info('Creator commerce is switched off.');

            return self::SUCCESS;
        }

        $this->info('Accrued '.$commissionService->accrueDelivered().' and reversed '.$commissionService->reverseCancelledOrRefunded().' commission(s).');

        return self::SUCCESS;
    }
}
