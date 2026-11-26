<?php

namespace App\Console\Commands;

use App\Services\New\QuickDelivery\Escalation\EscalationProcessorService;
use Illuminate\Console\Command;

class ProcessQuickEscalations extends Command
{
    protected $signature = 'quick:process-escalations';

    protected $description = 'Queue due escalation steps for Quick orders the vendor has not answered';

    public function handle(EscalationProcessorService $processor): int
    {
        $this->info('Queued '.$processor->queueDue().' escalation(s).');

        return self::SUCCESS;
    }
}
