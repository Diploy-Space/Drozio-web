<?php

namespace Modules\Wholesale\app\Services\New;

use App\Services\BaseService;
use App\Services\New\OrderService as CoreOrderService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Modules\Wholesale\app\Models\Fulfilment;
use Modules\Wholesale\app\Models\WarehousePickup;

class WarehousePickupService extends BaseService
{
    public const REASON_NOT_ELIGIBLE = 'order_not_ready_for_fulfilment';

    public const REASON_METHOD_DISABLED = 'fulfilment_method_disabled';

    public const REASON_ALREADY_SCHEDULED = 'pickup_already_scheduled';

    public const REASON_NOT_FOUND = 'pickup_not_found';

    public const REASON_ALREADY_RELEASED = 'pickup_already_released';

    public const REASON_EXPIRED = 'pickup_expired';

    public const REASON_LOCKED = 'pickup_locked';

    public const REASON_CODE_MISMATCH = 'pickup_code_mismatch';

    public const REASON_NO_WAREHOUSE = 'warehouse_not_configured';

    public function __construct(
        WarehousePickup $warehousePickup,
        private readonly OrderService $orderService,
        private readonly FulfilmentService $fulfilmentService,
        private readonly FulfilmentEventService $eventService,
        private readonly SettingsService $settings,
    ) {
        parent::__construct($warehousePickup);
    }

    public function findBy(array $params, array $relations = []): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function schedule(Model $order, int $sellerId, array $data): array
    {
        if (! $this->fulfilmentService->isOrderReady($order)) {
            return ['status' => false, 'reason' => self::REASON_NOT_ELIGIBLE];
        }

        if (! $this->settings->isMethodEnabled(Fulfilment::METHOD_WAREHOUSE_PICKUP)) {
            return ['status' => false, 'reason' => self::REASON_METHOD_DISABLED];
        }

        $name = $data['warehouse_name'] ?? $this->settings->value('warehouse_name');
        $address = $data['warehouse_address'] ?? $this->settings->value('warehouse_address');

        if (blank($name) || blank($address)) {
            return ['status' => false, 'reason' => self::REASON_NO_WAREHOUSE];
        }

        return DB::transaction(function () use ($order, $sellerId, $data, $name, $address): array {
            $fulfilment = $this->fulfilmentService->lockByOrder($order->id);

            if ($fulfilment !== null && $fulfilment->status !== Fulfilment::STATUS_PENDING) {
                return ['status' => false, 'reason' => self::REASON_ALREADY_SCHEDULED];
            }

            $fulfilment ??= $this->fulfilmentService->createFor($order->id, $sellerId, Fulfilment::METHOD_WAREHOUSE_PICKUP);

            $holdDays = (int) ($data['hold_days'] ?? $this->settings->value('pickup_hold_days'));

            $pickup = $this->query()->create([
                'fulfilment_id' => $fulfilment->id,
                'order_id' => $order->id,
                'warehouse_name' => $name,
                'warehouse_address' => $address,
                'contact_phone' => $data['contact_phone'] ?? $this->settings->value('warehouse_phone'),
                'pickup_code' => str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT),
                'ready_at' => now(),
                'expires_at' => now()->addDays($holdDays),
            ]);

            $fulfilment->update(['method' => Fulfilment::METHOD_WAREHOUSE_PICKUP, 'status' => Fulfilment::STATUS_READY]);

            $this->orderService->updateWhere(['id' => $order->id], ['order_status' => CoreOrderService::STATUS_PROCESSING]);

            $this->eventService->record($fulfilment, 'pickup_ready', Fulfilment::STATUS_READY, FulfilmentEventService::ACTOR_SELLER, $sellerId, null, ['pickup_id' => $pickup->id]);

            return ['status' => true, 'pickup' => $pickup, 'fulfilment' => $fulfilment->refresh()];
        });
    }

    public function release(Model $order, int $sellerId, int $pickupId, string $code, array $receiver): array
    {
        return DB::transaction(function () use ($order, $sellerId, $pickupId, $code, $receiver): array {
            $pickup = $this->query()->where(['id' => $pickupId, 'order_id' => $order->id])->lockForUpdate()->first();

            if ($pickup === null) {
                return ['status' => false, 'reason' => self::REASON_NOT_FOUND];
            }

            if ($pickup->status === WarehousePickup::STATUS_RELEASED) {
                return ['status' => false, 'reason' => self::REASON_ALREADY_RELEASED];
            }

            if ($pickup->expires_at !== null && $pickup->expires_at->isPast()) {
                $pickup->update(['status' => WarehousePickup::STATUS_EXPIRED]);

                return ['status' => false, 'reason' => self::REASON_EXPIRED];
            }

            if ($pickup->failed_attempts >= WarehousePickup::MAX_FAILED_ATTEMPTS) {
                return ['status' => false, 'reason' => self::REASON_LOCKED];
            }

            if (! hash_equals((string) $pickup->pickup_code, $code)) {
                $pickup->increment('failed_attempts');

                return ['status' => false, 'reason' => self::REASON_CODE_MISMATCH];
            }

            $pickup->update([
                'status' => WarehousePickup::STATUS_RELEASED,
                'released_at' => now(),
                'receiver_name' => $receiver['receiver_name'],
                'receiver_phone' => $receiver['receiver_phone'],
                'released_by_seller_id' => $sellerId,
            ]);

            $fulfilment = $this->fulfilmentService->find($pickup->fulfilment_id);
            $this->fulfilmentService->advance($fulfilment, Fulfilment::STATUS_PICKED_UP, FulfilmentEventService::ACTOR_SELLER, $sellerId);
            $this->orderService->updateWhere(['id' => $order->id], ['order_status' => CoreOrderService::STATUS_DELIVERED]);

            return ['status' => true, 'pickup' => $pickup->refresh()];
        });
    }

    public function expireOverdue(): int
    {
        return $this->query()
            ->where('status', WarehousePickup::STATUS_READY)
            ->where('expires_at', '<', now())
            ->update(['status' => WarehousePickup::STATUS_EXPIRED]);
    }
}
