<?php

namespace Modules\AI\app\Jobs;

use Illuminate\Bus\Queueable;
use Illuminate\Contracts\Queue\ShouldQueue;
use Illuminate\Foundation\Bus\Dispatchable;
use Illuminate\Queue\InteractsWithQueue;
use Illuminate\Queue\SerializesModels;
use Modules\AI\app\Services\New\Job\ImageJobProcessor;

class ProcessAiImageJob implements ShouldQueue
{
    use Dispatchable, InteractsWithQueue, Queueable, SerializesModels;

    public int $tries = 1;

    public int $timeout = 190;

    public function __construct(public readonly int $jobId)
    {
        $this->onQueue('ai_jobs');
    }

    public function handle(ImageJobProcessor $processor): void
    {
        $processor->process($this->jobId);
    }
}
