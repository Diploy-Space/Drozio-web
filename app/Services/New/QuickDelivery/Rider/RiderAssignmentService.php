<?php

namespace App\Services\New\QuickDelivery\Rider;

use App\Models\DeliveryMan;
use App\Models\Order;
use App\Models\QuickOrderMeta;
use App\Models\RiderAssignment;
use App\Services\BaseService;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class RiderAssignmentService extends BaseService
{
    public const REASON_NOT_FOUND = 'offer_not_found';

    public const REASON_EXPIRED = 'offer_expired';

    public const REASON_AT_CAPACITY = 'rider_at_capacity';

    public const REASON_ORDER_UNAVAILABLE = 'order_not_available';

    public const REASON_TAKEN = 'order_already_taken';

    public function __construct(
        RiderAssignment $riderAssignment,
        private readonly QuickOrderMetaService $orderMetaService,
    ) {
        parent::__construct($riderAssignment);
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

    public function findForRider(int $id, int $riderId, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->where('id', $id)->where('rider_id', $riderId)->first();
    }

    public function create(array $data): ?Model
    {
        return $this->query()->create([
            'order_id' => $data['order_id'],
            'rider_id' => $data['rider_id'],
            'sequence' => $data['sequence'],
            'status' => RiderAssignment::STATUS_OFFERED,
            'distance_to_store_km' => $data['distance_to_store_km'] ?? null,
            'offered_at' => now(),
            'expires_at' => $data['expires_at'],
        ]);
    }

    public function getLiveOffers(int $riderId, array $relations = []): Collection
    {
        return $this->query()
            ->with($relations)
            ->where('rider_id', $riderId)
            ->where('status', RiderAssignment::STATUS_OFFERED)
            ->where('expires_at', '>', now())
            ->orderBy('expires_at')
            ->get();
    }

    public function getActiveForRider(int $riderId, array $relations = []): Collection
    {
        return $this->query()->with($relations)->where('rider_id', $riderId)->whereIn('status', RiderAssignment::ACTIVE_STATUSES)->get();
    }

    public function countActiveForRider(int $riderId): int
    {
        return $this->query()->where('rider_id', $riderId)->whereNotNull('active_slot')->count();
    }

    public function accept(int $assignmentId, int $riderId): array
    {
        return DB::transaction(function () use ($assignmentId, $riderId): array {
            $assignment = $this->query()->where('id', $assignmentId)->where('rider_id', $riderId)->lockForUpdate()->first();

            if ($assignment === null || $assignment->status !== RiderAssignment::STATUS_OFFERED) {
                return ['status' => false, 'reason' => self::REASON_NOT_FOUND];
            }

            if ($assignment->expires_at->isPast()) {
                $assignment->update(['status' => RiderAssignment::STATUS_EXPIRED]);

                return ['status' => false, 'reason' => self::REASON_EXPIRED];
            }

            $rider = DeliveryMan::query()->whereKey($riderId)->lockForUpdate()->first();

            if ($this->countActiveForRider($riderId) >= max(1, (int) $rider->quick_capacity)) {
                return ['status' => false, 'reason' => self::REASON_AT_CAPACITY];
            }

            $meta = QuickOrderMeta::query()->where('order_id', $assignment->order_id)->lockForUpdate()->first();

            if ($meta === null || ! in_array($meta->status, [QuickOrderMeta::STATUS_ACCEPTED, QuickOrderMeta::STATUS_READY], true)) {
                $assignment->update(['status' => RiderAssignment::STATUS_CANCELLED]);

                return ['status' => false, 'reason' => self::REASON_ORDER_UNAVAILABLE];
            }

            try {
                $assignment->update([
                    'status' => RiderAssignment::STATUS_ACCEPTED,
                    'active_slot' => 1,
                    'pickup_code' => (string) random_int(100000, 999999),
                    'responded_at' => now(),
                ]);
            } catch (UniqueConstraintViolationException) {
                return ['status' => false, 'reason' => self::REASON_TAKEN];
            }

            Order::query()->where('id', $assignment->order_id)->update([
                'delivery_man_id' => $riderId,
                'deliveryman_assigned_at' => now(),
                'delivery_type' => 'self_delivery',
            ]);

            $this->orderMetaService->recordEvent($assignment->order_id, 'rider_assigned', QuickOrderMetaService::ACTOR_RIDER, $riderId);

            return ['status' => true, 'assignment' => $assignment->refresh()];
        });
    }

    public function reject(int $assignmentId, int $riderId, ?string $reason): bool
    {
        return (bool) $this->query()
            ->where('id', $assignmentId)
            ->where('rider_id', $riderId)
            ->where('status', RiderAssignment::STATUS_OFFERED)
            ->update(['status' => RiderAssignment::STATUS_REJECTED, 'responded_at' => now(), 'reject_reason' => $reason !== null ? mb_substr($reason, 0, 255) : null]);
    }

    public function expireStale(): int
    {
        return $this->query()
            ->where('status', RiderAssignment::STATUS_OFFERED)
            ->where('expires_at', '<=', now())
            ->update(['status' => RiderAssignment::STATUS_EXPIRED]);
    }

    public function cancelOpenForOrder(int $orderId): int
    {
        return $this->query()
            ->where('order_id', $orderId)
            ->whereIn('status', [RiderAssignment::STATUS_OFFERED, ...RiderAssignment::ACTIVE_STATUSES])
            ->update(['status' => RiderAssignment::STATUS_CANCELLED, 'active_slot' => null]);
    }

    public function release(int $assignmentId): ?Model
    {
        return DB::transaction(function () use ($assignmentId): ?Model {
            $assignment = $this->query()->where('id', $assignmentId)->lockForUpdate()->first();

            if ($assignment === null || ! in_array($assignment->status, [RiderAssignment::STATUS_OFFERED, RiderAssignment::STATUS_ACCEPTED], true)) {
                return null;
            }

            $assignment->update(['status' => RiderAssignment::STATUS_CANCELLED, 'active_slot' => null, 'responded_at' => now()]);

            Order::query()->where('id', $assignment->order_id)->where('delivery_man_id', $assignment->rider_id)->update(['delivery_man_id' => null]);
            $this->orderMetaService->recordEvent($assignment->order_id, 'rider_released', QuickOrderMetaService::ACTOR_ADMIN);

            return $assignment->refresh();
        });
    }

    public function update(mixed $id, array $data): ?Model
    {
        $assignment = $this->query()->find($id);

        if ($assignment === null) {
            return null;
        }

        $assignment->update($data);

        return $assignment->refresh();
    }
}
