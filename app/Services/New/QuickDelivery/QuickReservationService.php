<?php

namespace App\Services\New\QuickDelivery;

use App\Exceptions\InsufficientStockException;
use App\Models\QuickInventory;
use App\Models\QuickReservation;
use App\Services\BaseService;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class QuickReservationService extends BaseService
{
    public function __construct(QuickReservation $quickReservation)
    {
        parent::__construct($quickReservation);
    }

    public function hold(int $quickStoreId, array $quantitiesByProduct, ?int $ttlMinutes = null): string
    {
        $group = (string) Str::uuid();
        $expiresAt = now()->addMinutes($ttlMinutes ?? (int) config('quick_delivery.reservation_ttl_minutes', 10));

        DB::transaction(function () use ($quickStoreId, $quantitiesByProduct, $group, $expiresAt): void {
            ksort($quantitiesByProduct);

            foreach ($quantitiesByProduct as $productId => $quantity) {
                $inventory = QuickInventory::query()
                    ->where('quick_store_id', $quickStoreId)
                    ->where('product_id', $productId)
                    ->where('is_active', true)
                    ->lockForUpdate()
                    ->first();

                if ($inventory === null || $quantity < 1 || $inventory->availableQuantity() < $quantity) {
                    throw new InsufficientStockException();
                }

                $inventory->increment('reserved_quantity', $quantity);

                $this->query()->create([
                    'reservation_group' => $group,
                    'quick_inventory_id' => $inventory->id,
                    'quantity' => $quantity,
                    'status' => QuickReservation::STATUS_HELD,
                    'expires_at' => $expiresAt,
                ]);
            }
        });

        return $group;
    }

    public function attachToOrder(string $group, int $orderId): int
    {
        return $this->query()
            ->where('reservation_group', $group)
            ->where('status', QuickReservation::STATUS_HELD)
            ->update(['order_id' => $orderId, 'expires_at' => null]);
    }

    public function release(string $group): int
    {
        return DB::transaction(function () use ($group): int {
            $held = $this->query()
                ->where('reservation_group', $group)
                ->where('status', QuickReservation::STATUS_HELD)
                ->lockForUpdate()
                ->get();

            foreach ($held as $reservation) {
                QuickInventory::query()->whereKey($reservation->quick_inventory_id)->decrement('reserved_quantity', $reservation->quantity);
                $reservation->update(['status' => QuickReservation::STATUS_RELEASED]);
            }

            return $held->count();
        });
    }

    public function commit(string $group): int
    {
        return DB::transaction(function () use ($group): int {
            $held = $this->query()
                ->where('reservation_group', $group)
                ->where('status', QuickReservation::STATUS_HELD)
                ->lockForUpdate()
                ->get();

            foreach ($held as $reservation) {
                QuickInventory::query()->whereKey($reservation->quick_inventory_id)->update([
                    'stock_quantity' => DB::raw('GREATEST(stock_quantity - '.(int) $reservation->quantity.', 0)'),
                    'reserved_quantity' => DB::raw('GREATEST(reserved_quantity - '.(int) $reservation->quantity.', 0)'),
                ]);
                $reservation->update(['status' => QuickReservation::STATUS_COMMITTED]);
            }

            return $held->count();
        });
    }

    public function releaseExpired(): int
    {
        $groups = $this->query()
            ->where('status', QuickReservation::STATUS_HELD)
            ->whereNull('order_id')
            ->where('expires_at', '<', now())
            ->distinct()
            ->pluck('reservation_group');

        return $groups->sum(fn (string $group) => $this->release($group));
    }
}
