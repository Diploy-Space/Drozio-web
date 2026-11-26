<?php

namespace App\Services\New\QuickDelivery\Escalation;

use App\Models\EscalationStep;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class EscalationStepService extends BaseService
{
    private const FIELDS = ['channel', 'delay_seconds', 'max_attempts', 'retry_interval_seconds', 'is_active'];

    public function __construct(EscalationStep $escalationStep)
    {
        parent::__construct($escalationStep);
    }

    public function getList(array $filters = []): Collection
    {
        $query = $this->query()->orderBy('delay_seconds')->orderBy('id');

        $this->applyFilters($query, $filters);

        return $query->get();
    }

    public function find(mixed $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function create(array $data): ?Model
    {
        return $this->query()->create(array_intersect_key($data, array_flip(self::FIELDS)));
    }

    public function update(mixed $id, array $data): ?Model
    {
        $step = $this->query()->find($id);

        if ($step === null) {
            return null;
        }

        $step->update(array_intersect_key($data, array_flip(self::FIELDS)));

        return $step->refresh();
    }

    public function updateStatus(mixed $id, bool $status): bool
    {
        return (bool) $this->query()->where('id', $id)->update(['is_active' => $status]);
    }

    public function delete(mixed $id): bool
    {
        return (bool) $this->query()->where('id', $id)->delete();
    }
}
