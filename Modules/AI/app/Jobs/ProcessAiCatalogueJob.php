<?php

namespace Modules\AI\app\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\AI\app\Services\New\Job\CatalogueJobProcessor;

class ProcessAiCatalogueJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 120;

    public function __construct(public readonly int $jobId)
    {
        $this->onQueue('ai_jobs');
    }

    public function handle(CatalogueJobProcessor $processor): void
    {
        $processor->process($this->jobId);
    }
}
