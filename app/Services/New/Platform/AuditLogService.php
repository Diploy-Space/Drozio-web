<?php

namespace App\Services\New\Platform;

use App\Models\AuditLog;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class AuditLogService extends BaseService
{
    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_VENDOR = 'vendor';

    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_DELIVERY_MAN = 'delivery_man';

    public const ACTOR_SYSTEM = 'system';

    public function __construct(AuditLog $auditLog)
    {
        parent::__construct($auditLog);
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
            ->when($searchValue, fn (Builder $builder) => $builder->where(function (Builder $inner) use ($searchValue): void {
                $inner->where('action', 'like', "%{$searchValue}%")
                    ->orWhere('subject_type', 'like', "%{$searchValue}%")
                    ->when(is_numeric($searchValue), fn (Builder $query) => $query->orWhere('subject_id', $searchValue)->orWhere('actor_id', $searchValue));
            }))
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

    public function create(array $data): ?Model
    {
        return $this->query()->create(array_filter([
            'actor_type' => $data['actor_type'] ?? self::ACTOR_SYSTEM,
            'actor_id' => $data['actor_id'] ?? null,
            'action' => $data['action'],
            'subject_type' => $data['subject_type'] ?? null,
            'subject_id' => $data['subject_id'] ?? null,
            'old_values' => $data['old_values'] ?? null,
            'new_values' => $data['new_values'] ?? null,
            'context' => $data['context'] ?? null,
            'ip_address' => $data['ip_address'] ?? null,
            'user_agent' => isset($data['user_agent']) ? mb_substr((string) $data['user_agent'], 0, 255) : null,
        ], static fn ($value) => $value !== null));
    }

    public function record(
        string $action,
        string $actorType,
        ?int $actorId,
        ?Model $subject = null,
        array $oldValues = [],
        array $newValues = [],
        array $context = [],
        ?string $ipAddress = null,
        ?string $userAgent = null,
    ): AuditLog {
        return $this->create([
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'action' => $action,
            'subject_type' => $subject?->getMorphClass(),
            'subject_id' => $subject?->getKey(),
            'old_values' => $oldValues ?: null,
            'new_values' => $newValues ?: null,
            'context' => $context ?: null,
            'ip_address' => $ipAddress,
            'user_agent' => $userAgent,
        ]);
    }

    public function getActionList(): array
    {
        return $this->query()->select('action')->distinct()->orderBy('action')->pluck('action')->all();
    }
}
