<?php

namespace App\Services\New\QuickDelivery;

use App\Models\QuickOrderEvent;
use App\Models\QuickOrderMeta;
use App\Models\RiderAssignment;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class QuickOrderMetaService extends BaseService
{
    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_VENDOR = 'vendor';

    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_SYSTEM = 'system';

    public const ACTOR_RIDER = 'rider';

    private const TRANSITIONS = [
        QuickOrderMeta::STATUS_PLACED => [QuickOrderMeta::STATUS_ACCEPTED, QuickOrderMeta::STATUS_REJECTED, QuickOrderMeta::STATUS_CANCELLED],
        QuickOrderMeta::STATUS_ACCEPTED => [QuickOrderMeta::STATUS_READY, QuickOrderMeta::STATUS_CANCELLED],
        QuickOrderMeta::STATUS_READY => [QuickOrderMeta::STATUS_DISPATCHED, QuickOrderMeta::STATUS_CANCELLED],
        QuickOrderMeta::STATUS_DISPATCHED => [QuickOrderMeta::STATUS_DELIVERED],
    ];

    private const CUSTOMER_CANCELLABLE = [QuickOrderMeta::STATUS_PLACED, QuickOrderMeta::STATUS_ACCEPTED];

    public function __construct(
        QuickOrderMeta $quickOrderMeta,
        private readonly QuickReservationService $reservationService,
        private readonly QuickOrderCoreSyncService $coreSyncService,
    )
    {
        parent::__construct($quickOrderMeta);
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

    public function findBy(array $params, array $relations = []): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function create(array $data): ?Model
    {
        return DB::transaction(function () use ($data): Model {
            $meta = $this->query()->create(array_filter([
                'order_id' => $data['order_id'],
                'quick_store_id' => $data['quick_store_id'],
                'service_zone_id' => $data['service_zone_id'] ?? null,
                'reservation_group' => $data['reservation_group'] ?? null,
                'status' => QuickOrderMeta::STATUS_PLACED,
                'distance_km' => $data['distance_km'] ?? null,
                'delivery_fee' => $data['delivery_fee'] ?? 0,
                'estimated_minutes' => $data['estimated_minutes'],
                'target_minutes' => $data['target_minutes'],
                'estimated_delivery_at' => now()->addMinutes((int) $data['estimated_minutes']),
                'accept_deadline_at' => $data['accept_deadline_at'] ?? null,
            ], static fn ($value) => $value !== null));

            $this->recordEvent($meta->order_id, 'order_placed', $data['actor_type'] ?? self::ACTOR_CUSTOMER, $data['actor_id'] ?? null);

            return $meta;
        });
    }

    public function getListForCustomer(int $customerId, int $dataLimit = 10, ?int $page = null, array $relations = []): LengthAwarePaginator
    {
        return $this->query()
            ->with($relations)
            ->whereHas('order', fn (Builder $order) => $order->where('customer_id', (string) $customerId))
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function findForCustomer(int $orderId, int $customerId, array $relations = []): ?Model
    {
        return $this->query()
            ->with($relations)
            ->where('order_id', $orderId)
            ->whereHas('order', fn (Builder $order) => $order->where('customer_id', (string) $customerId))
            ->first();
    }

    public function canTransition(string $from, string $to): bool
    {
        return in_array($to, self::TRANSITIONS[$from] ?? [], true);
    }

    public function canCustomerCancel(QuickOrderMeta $meta): bool
    {
        return in_array($meta->status, self::CUSTOMER_CANCELLABLE, true);
    }

    public function transition(int $orderId, string $to, string $actorType, ?int $actorId = null, ?string $note = null, bool $isPaid = false): ?Model
    {
        return DB::transaction(function () use ($orderId, $to, $actorType, $actorId, $note, $isPaid): ?Model {
            $meta = $this->query()->where('order_id', $orderId)->lockForUpdate()->first();

            if ($meta === null || ! $this->canTransition($meta->status, $to)) {
                return null;
            }

            $updates = ['status' => $to];

            match ($to) {
                QuickOrderMeta::STATUS_ACCEPTED => $updates['accepted_at'] = now(),
                QuickOrderMeta::STATUS_READY => $updates['ready_at'] = now(),
                QuickOrderMeta::STATUS_DELIVERED => $updates['delivered_at'] = now(),
                QuickOrderMeta::STATUS_CANCELLED, QuickOrderMeta::STATUS_REJECTED => $updates += [
                    'cancelled_at' => now(),
                    'cancelled_by' => $actorType,
                    'cancel_reason' => $note !== null ? mb_substr($note, 0, 255) : null,
                    'refund_required' => $isPaid,
                ],
                default => null,
            };

            $meta->update($updates);

            if (in_array($to, [QuickOrderMeta::STATUS_CANCELLED, QuickOrderMeta::STATUS_REJECTED], true)) {
                RiderAssignment::query()
                    ->where('order_id', $orderId)
                    ->whereIn('status', [RiderAssignment::STATUS_OFFERED, ...RiderAssignment::ACTIVE_STATUSES])
                    ->update(['status' => RiderAssignment::STATUS_CANCELLED, 'active_slot' => null]);
            }

            if ($meta->reservation_group !== null) {
                in_array($to, [QuickOrderMeta::STATUS_CANCELLED, QuickOrderMeta::STATUS_REJECTED], true)
                    ? $this->reservationService->release($meta->reservation_group)
                    : ($to === QuickOrderMeta::STATUS_DELIVERED ? $this->reservationService->commit($meta->reservation_group) : null);
            }

            $this->coreSyncService->sync($orderId, $to);
            $this->recordEvent($orderId, 'order_'.$to, $actorType, $actorId, $note);

            return $meta->refresh();
        });
    }

    public function recordEvent(int $orderId, string $eventType, string $actorType, ?int $actorId = null, ?string $note = null, array $meta = []): QuickOrderEvent
    {
        return QuickOrderEvent::query()->create([
            'order_id' => $orderId,
            'event_type' => $eventType,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'note' => $note !== null ? mb_substr($note, 0, 255) : null,
            'meta' => $meta ?: null,
        ]);
    }

    public function getTimeline(int $orderId): Collection
    {
        return QuickOrderEvent::query()->where('order_id', $orderId)->orderBy('id')->get();
    }
}
