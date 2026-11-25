<?php

namespace App\Services\New\QuickDelivery\Escalation;

use App\Models\OrderEscalation;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

class OrderEscalationService extends BaseService
{
    public function __construct(OrderEscalation $orderEscalation)
    {
        parent::__construct($orderEscalation);
    }

    public function getList(
        ?string $searchValue = null,
        int|string $dataLimit = DEFAULT_DATA_LIMIT,
        ?int $page = null,
        array $relations = [],
        array $withCount = [],
        array $filters = [],
        ?string $sortBy = null,
    ): Collection|LengthAwarePaginator {
        $query = $this->query()
            ->with($relations)
            ->withCount($withCount)
            ->when($searchValue, fn (Builder $builder) => $builder->where('order_id', $searchValue))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $dataLimit === 'all'
            ? $query->get()
            : $query->paginate(perPage: (int) $dataLimit, page: $page)
                ->appends($this->listQueryString($searchValue, $sortBy, $filters));
    }

    public function find(mixed $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function findBy(array $params, array $relations = []): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function create(array $data): ?Model
    {
        try {
            return $this->query()->create([
                'order_id' => $data['order_id'],
                'step_id' => $data['step_id'],
                'channel' => $data['channel'],
                'attempt' => $data['attempt'],
                'status' => OrderEscalation::STATUS_QUEUED,
                'scheduled_at' => $data['scheduled_at'],
            ]);
        } catch (UniqueConstraintViolationException) {
            return null;
        }
    }

    public function getForOrders(array $orderIds): Collection
    {
        return $this->query()->whereIn('order_id', $orderIds)->get();
    }

    public function claim(int $id): ?Model
    {
        $claimed = $this->query()
            ->where('id', $id)
            ->where('status', OrderEscalation::STATUS_QUEUED)
            ->update(['status' => OrderEscalation::STATUS_SENDING]);

        return $claimed === 1 ? $this->query()->find($id) : null;
    }

    public function recordResult(OrderEscalation $escalation, array $result): bool
    {
        return $escalation->update([
            'status' => $result['ok'] ? OrderEscalation::STATUS_SENT : OrderEscalation::STATUS_FAILED,
            'provider' => $result['provider'] ?? null,
            'provider_reference' => $result['reference'] ?? null,
            'provider_response' => $this->sanitize($result['response'] ?? []),
            'error_message' => $result['error'] ?? null,
            'sent_at' => $result['ok'] ? now() : null,
        ]);
    }

    public function skip(OrderEscalation $escalation, string $reason): bool
    {
        return $escalation->update(['status' => OrderEscalation::STATUS_SKIPPED, 'error_message' => $reason]);
    }

    public function skipQueuedForOrder(int $orderId, string $reason): int
    {
        return $this->query()
            ->where('order_id', $orderId)
            ->where('status', OrderEscalation::STATUS_QUEUED)
            ->update(['status' => OrderEscalation::STATUS_SKIPPED, 'error_message' => $reason]);
    }

    private function sanitize(array $response): array
    {
        array_walk_recursive($response, static function (&$value, $key): void {
            if (is_string($key) && preg_match('/token|secret|password|authorization/i', $key)) {
                $value = '[redacted]';
            }
        });

        return $response;
    }
}
