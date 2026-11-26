<?php

namespace App\Services\New\QuickDelivery;

use App\Models\QuickCart;
use App\Models\QuickCartItem;
use App\Models\QuickInventory;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class QuickCartService extends BaseService
{
    public const REASON_ADDED = 'added';

    public const REASON_UPDATED = 'updated';

    public const REASON_NOT_AVAILABLE = 'product_not_available_at_store';

    public const REASON_STOCK_LIMITED = 'stock_limited';

    public const REASON_BELOW_MINIMUM_QUANTITY = 'below_minimum_order_quantity';

    public const REASON_STORE_MISMATCH = 'cart_has_items_from_another_store';

    public const REASON_VARIANTS_UNSUPPORTED = 'product_has_variants';

    public const REASON_ITEM_NOT_FOUND = 'item_not_found';

    public function __construct(
        QuickCart $quickCart,
        private readonly QuickInventoryService $inventoryService,
        private readonly QuickStoreService $quickStoreService,
        private readonly QuickServiceZoneService $zoneService,
        private readonly QuickDistanceService $distanceService,
    ) {
        parent::__construct($quickCart);
    }

    public function findBy(array $params, array $relations = ['items.product', 'quickStore.shop', 'quickStore.serviceZone']): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function addItem(int $customerId, int $quickStoreId, int $productId, int $quantity): array
    {
        return DB::transaction(function () use ($customerId, $quickStoreId, $productId, $quantity): array {
            $cart = $this->query()->where('customer_id', $customerId)->lockForUpdate()->first();

            if ($cart !== null && $cart->quick_store_id !== $quickStoreId && $cart->items()->exists()) {
                return ['status' => false, 'reason' => self::REASON_STORE_MISMATCH];
            }

            $inventory = $this->inventoryService->findAvailable($productId, $quickStoreId);

            if ($inventory === null || ! $inventory->quickStore->is_enabled) {
                return ['status' => false, 'reason' => self::REASON_NOT_AVAILABLE];
            }

            if ($this->hasVariants($inventory)) {
                return ['status' => false, 'reason' => self::REASON_VARIANTS_UNSUPPORTED];
            }

            $cart ??= $this->query()->create(['customer_id' => $customerId, 'quick_store_id' => $quickStoreId]);

            if ($cart->quick_store_id !== $quickStoreId) {
                $cart->update(['quick_store_id' => $quickStoreId]);
            }

            $existing = $cart->items()->where('product_id', $productId)->first();
            $newQuantity = ($existing?->quantity ?? 0) + $quantity;

            $failure = $this->quantityFailure($inventory, $newQuantity);

            if ($failure !== null) {
                return ['status' => false, 'reason' => $failure];
            }

            $existing === null
                ? $cart->items()->create(['product_id' => $productId, 'quantity' => $newQuantity])
                : $existing->update(['quantity' => $newQuantity]);

            return ['status' => true, 'reason' => self::REASON_ADDED, 'cart' => $cart->fresh(['items.product', 'quickStore.shop', 'quickStore.serviceZone'])];
        });
    }

    public function updateItem(int $customerId, int $itemId, int $quantity): array
    {
        return DB::transaction(function () use ($customerId, $itemId, $quantity): array {
            $item = $this->ownedItem($customerId, $itemId);

            if ($item === null) {
                return ['status' => false, 'reason' => self::REASON_ITEM_NOT_FOUND];
            }

            $inventory = $this->inventoryService->findAvailable($item->product_id, $item->cart->quick_store_id);

            if ($inventory === null) {
                return ['status' => false, 'reason' => self::REASON_NOT_AVAILABLE];
            }

            $failure = $this->quantityFailure($inventory, $quantity);

            if ($failure !== null) {
                return ['status' => false, 'reason' => $failure];
            }

            $item->update(['quantity' => $quantity]);

            return ['status' => true, 'reason' => self::REASON_UPDATED, 'cart' => $item->cart->fresh(['items.product', 'quickStore.shop', 'quickStore.serviceZone'])];
        });
    }

    public function removeItem(int $customerId, int $itemId): bool
    {
        $item = $this->ownedItem($customerId, $itemId);

        return $item !== null && $item->delete();
    }

    public function clear(int $customerId): bool
    {
        return (bool) $this->query()->where('customer_id', $customerId)->delete();
    }

    public function quote(QuickCart $cart, float $latitude, float $longitude): array
    {
        $store = $cart->quickStore;
        $zone = $this->zoneService->resolveForStore($store->serviceZone);
        $distance = round($this->distanceService->kilometres($latitude, $longitude, $store->latitude, $store->longitude), 2);
        $radius = $store->radius_km ?? $zone->radius_km;

        $lines = [];
        $subtotal = 0.0;
        $issues = [];

        foreach ($cart->items as $item) {
            $inventory = $this->inventoryService->findAvailable($item->product_id, $store->id);
            $unitPrice = (float) $item->product->unit_price;
            $discount = (float) getProductPriceByType(product: $item->product, type: 'discounted_amount', result: 'value', price: $unitPrice);
            $unitNet = max(0.0, $unitPrice - $discount);
            $lineTotal = round($unitNet * $item->quantity, 2);
            $subtotal += $lineTotal;

            if ($inventory === null || $inventory->availableQuantity() < $item->quantity) {
                $issues[] = ['product_id' => $item->product_id, 'reason' => self::REASON_STOCK_LIMITED];
            }

            $lines[] = [
                'item_id' => $item->id,
                'product_id' => $item->product_id,
                'quantity' => $item->quantity,
                'unit_price' => $this->money($unitPrice),
                'discount' => $this->money($discount),
                'line_total' => $this->money($lineTotal),
            ];
        }

        $subtotal = round($subtotal, 2);
        $fee = $this->zoneService->calculateDeliveryFee($zone, $distance, $subtotal);
        $estimate = $this->quickStoreService->estimateDeliveryMinutes($store, $distance);

        $serviceable = $distance <= $radius && $store->is_enabled && $store->is_accepting_orders && $this->quickStoreService->isOpenNow($store);
        $meetsMinimum = $subtotal >= (float) $zone->min_order_amount;

        return [
            'store_id' => $store->id,
            'serviceable' => $serviceable,
            'meets_minimum_order' => $meetsMinimum,
            'minimum_order_amount' => $this->money((float) $zone->min_order_amount),
            'distance_km' => $distance,
            'items' => $lines,
            'subtotal' => $this->money($subtotal),
            'delivery_fee' => $fee,
            'total' => $this->money($subtotal + (float) $fee),
            'tax_note' => 'Taxes are applied by the order engine when the order is placed.',
            'delivery' => $estimate,
            'issues' => $issues,
            'can_place_order' => $serviceable && $meetsMinimum && $issues === [] && $lines !== [],
        ];
    }

    private function ownedItem(int $customerId, int $itemId): ?QuickCartItem
    {
        return QuickCartItem::query()
            ->with(['cart', 'product'])
            ->whereKey($itemId)
            ->whereHas('cart', fn ($cart) => $cart->where('customer_id', $customerId))
            ->first();
    }

    private function quantityFailure(QuickInventory $inventory, int $quantity): ?string
    {
        if ($quantity < (int) $inventory->product->minimum_order_qty) {
            return self::REASON_BELOW_MINIMUM_QUANTITY;
        }

        return $inventory->availableQuantity() < $quantity ? self::REASON_STOCK_LIMITED : null;
    }

    private function hasVariants(QuickInventory $inventory): bool
    {
        $variation = json_decode((string) ($inventory->product->retailDetail?->variation ?? '[]'), true);

        return is_array($variation) && $variation !== [];
    }

    private function money(float $amount): string
    {
        return number_format($amount, 2, '.', '');
    }
}
