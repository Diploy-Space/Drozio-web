<?php

namespace App\Console\Commands;

use App\Services\New\QuickDelivery\QuickReservationService;
use Illuminate\Console\Command;

class ReleaseExpiredQuickReservations extends Command
{
    protected $signature = 'quick:release-expired-reservations';

    protected $description = 'Release Quick stock reservations that were never turned into an order';

    public function handle(QuickReservationService $reservationService): int
    {
        $this->info('Released '.$reservationService->releaseExpired().' expired reservation(s).');

        return self::SUCCESS;
    }
}
