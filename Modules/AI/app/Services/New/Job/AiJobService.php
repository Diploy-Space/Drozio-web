<?php

namespace Modules\AI\app\Services\New\Job;

use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Model;
use Modules\AI\app\Models\AiJob;

class AiJobService extends BaseService
{
    public function __construct(AiJob $aiJob)
    {
        parent::__construct($aiJob);
    }

    public function find(mixed $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function findForSeller(int $id, int $sellerId, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->where('id', $id)->where('seller_id', $sellerId)->first();
    }

    public function getListForSeller(int $sellerId, ?string $kind, int $dataLimit = 20, ?int $page = null, array $relations = []): LengthAwarePaginator
    {
        return $this->query()
            ->with($relations)
            ->where('seller_id', $sellerId)
            ->when($kind !== null, fn ($query) => $query->where('kind', $kind))
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function create(array $data): ?Model
    {
        return $this->query()->create(array_merge(['status' => AiJob::STATUS_QUEUED, 'progress' => 0], $data));
    }

    public function update(mixed $id, array $data): ?Model
    {
        $job = $this->query()->find($id);

        if ($job === null) {
            return null;
        }

        $job->update($data);

        return $job->refresh();
    }

    public function claimForProcessing(int $id): ?Model
    {
        $claimed = $this->query()
            ->where('id', $id)
            ->where('status', AiJob::STATUS_QUEUED)
            ->update(['status' => AiJob::STATUS_PROCESSING, 'progress' => 5, 'started_at' => now(), 'error_code' => null, 'error_message' => null]);

        return $claimed === 1 ? $this->query()->find($id) : null;
    }

    public function updateProgress(int $id, int $progress): int
    {
        return $this->query()->where('id', $id)->update(['progress' => min(99, max(0, $progress))]);
    }

    public function startRegeneration(AiJob $job, int $credits): ?Model
    {
        $updated = $this->query()
            ->where('id', $job->id)
            ->whereIn('status', [AiJob::STATUS_COMPLETED, AiJob::STATUS_FAILED])
            ->update([
                'status' => AiJob::STATUS_QUEUED,
                'progress' => 0,
                'attempt' => $job->attempt + 1,
                'regenerate_count' => $job->regenerate_count + 1,
                'credits_held' => $credits,
                'error_code' => null,
                'error_message' => null,
                'completed_at' => null,
            ]);

        return $updated === 1 ? $this->query()->find($job->id) : null;
    }
}
