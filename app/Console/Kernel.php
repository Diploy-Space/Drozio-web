<?php

namespace App\Console;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Foundation\Console\Kernel as ConsoleKernel;

class Kernel extends ConsoleKernel
{
    protected $commands = [];

    protected function schedule(Schedule $schedule): void
    {
        $schedule->command('drojio:prune-idempotency-keys')->daily();
        $schedule->command('quick:process-escalations')->everyTenSeconds()->withoutOverlapping();
        $schedule->command('quick:release-expired-reservations')->everyMinute()->withoutOverlapping();
    }

    protected function commands(): void
    {
        $this->load(__DIR__.'/Commands');
    }
}
