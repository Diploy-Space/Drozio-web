<?php

namespace Modules\AI\app\Services\New\Job;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Models\AiJob;

class AiJobLifecycleService
{
    public function __construct(
        private readonly AiJobService $jobService,
        private readonly AiUsageLedgerService $ledgerService,
        private readonly AiProviderConfigService $providerConfigService,
    ) {}

    public function fail(AiJob $job, string $code, string $message): ?Model
    {
        return DB::transaction(function () use ($job, $code, $message): ?Model {
            $fresh = $this->jobService->find($job->id);

            if ($fresh === null || $fresh->credits_held > 0 && $this->refund($fresh) === null) {
                return null;
            }

            return $this->jobService->update($job->id, [
                'status' => AiJob::STATUS_FAILED,
                'progress' => 0,
                'credits_held' => 0,
                'error_code' => $code,
                'error_message' => mb_substr($message, 0, 1000),
                'completed_at' => now(),
            ]);
        });
    }

    public function complete(AiJob $job, array $data): ?Model
    {
        return $this->jobService->update($job->id, array_merge([
            'status' => AiJob::STATUS_COMPLETED,
            'progress' => 100,
            'completed_at' => now(),
            'error_code' => null,
            'error_message' => null,
        ], $data));
    }

    private function refund(Model $job): ?Model
    {
        return $this->ledgerService->refund($job->seller_id, $job->id, $job->kind, $job->credits_held, 'USD', 'job_failed');
    }
}
