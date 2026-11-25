<?php

namespace App\Jobs\Quick;

use App\Services\New\QuickDelivery\Escalation\EscalationProcessorService;
use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;

class DeliverEscalationJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 60;

    public function __construct(public readonly int $escalationId)
    {
        $this->onQueue('quick_escalation');
    }

    public function handle(EscalationProcessorService $processor): void
    {
        $processor->deliver($this->escalationId);
    }
}
