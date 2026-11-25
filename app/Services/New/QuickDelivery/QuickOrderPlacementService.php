<?php

namespace App\Services\New\QuickDelivery;

use App\Events\CheckoutCartStateRequestedEvent;
use App\Exceptions\InsufficientStockException;
use App\Models\Cart;
use App\Models\QuickCart;
use App\Models\ShippingAddress;
use App\Models\User;
use App\Services\New\AdminService;
use App\Services\New\BusinessSettingService;
use App\Services\New\CartService;
use App\Services\New\OrderDetailsRewardsService;
use App\Services\New\OrderPlacementService;
use App\Services\New\OrderService;
use App\Services\New\ReferralCustomerService;
use App\Services\New\VendorService;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Throwable;

class QuickOrderPlacementService
{
    public const REASON_NOT_PLACEABLE = 'cart_cannot_be_placed';

    public const REASON_ADDRESS_WITHOUT_LOCATION = 'address_has_no_location';

    public const REASON_STOCK_LIMITED = 'stock_limited';

    public const REASON_PRODUCT_NOT_SOLD_BY_STORE = 'product_not_sold_by_store';

    public const REASON_FAILED = 'order_placement_failed';

    private const LOCK_SECONDS = 30;

    public function __construct(
        private readonly QuickCartService $quickCartService,
        private readonly QuickReservationService $reservationService,
        private readonly QuickOrderMetaService $orderMetaService,
        private readonly QuickDistanceService $distanceService,
        private readonly OrderPlacementService $orderPlacementService,
        private readonly BusinessSettingService $businessSettingService,
        private readonly AdminService $adminService,
        private readonly VendorService $vendorService,
        private readonly ReferralCustomerService $referralCustomerService,
    ) {}

    public function place(User $customer, QuickCart $cart, ShippingAddress $address, ?string $note): array
    {
        $cart->loadMissing(['items.product', 'quickStore.shop', 'quickStore.serviceZone']);

        if (! $this->distanceService->isValidCoordinate($address->latitude, $address->longitude)) {
            return ['status' => false, 'reason' => self::REASON_ADDRESS_WITHOUT_LOCATION];
        }

        $quote = $this->quickCartService->quote($cart, (float) $address->latitude, (float) $address->longitude);

        if (! $quote['can_place_order']) {
            return ['status' => false, 'reason' => self::REASON_NOT_PLACEABLE, 'quote' => $quote];
        }

        if ($this->hasProductFromAnotherSeller($cart)) {
            return ['status' => false, 'reason' => self::REASON_PRODUCT_NOT_SOLD_BY_STORE];
        }

        try {
            $reservationGroup = $this->reservationService->hold(
                $cart->quick_store_id,
                $cart->items->pluck('quantity', 'product_id')->all(),
            );
        } catch (InsufficientStockException) {
            return ['status' => false, 'reason' => self::REASON_STOCK_LIMITED];
        }

        try {
            $orderId = Cache::lock('quick-checkout:'.$customer->id, self::LOCK_SECONDS)
                ->block(self::LOCK_SECONDS, fn () => DB::transaction(
                    fn () => $this->persist($customer, $cart, $address, $note, $quote, $reservationGroup),
                ));
        } catch (Throwable $exception) {
            $this->reservationService->release($reservationGroup);
            report($exception);

            return ['status' => false, 'reason' => self::REASON_FAILED];
        }

        return ['status' => true, 'order_id' => $orderId, 'quote' => $quote];
    }

    private function persist(User $customer, QuickCart $cart, ShippingAddress $address, ?string $note, array $quote, string $reservationGroup): int
    {
        $previouslyChecked = Cart::query()
            ->where('customer_id', $customer->id)
            ->where('is_guest', 0)
            ->where('is_checked', 1)
            ->pluck('id')
            ->all();

        Cart::query()->whereIn('id', $previouslyChecked)->update(['is_checked' => 0]);

        $cartGroupId = $this->insertQuickCartRows($customer, $cart);

        $cartState = $this->requestCartState($customer, $address);
        $vendorCarts = $this->withQuickDelivery($cartState['vendor_carts'], $cartGroupId, (float) $quote['delivery_fee']);

        $placement = $this->orderPlacementService->placeOrders(
            vendorWiseCartList: $this->withAdminCommissions($vendorCarts),
            orderCustomer: ['id' => $customer->id, 'is_guest' => 0],
            customer: $customer,
            orderData: [
                'order_status' => OrderService::STATUS_PENDING,
                'payment_method' => OrderService::PAYMENT_METHOD_CASH_ON_DELIVERY,
                'payment_status' => OrderService::PAYMENT_STATUS_UNPAID,
                'transaction_ref' => '',
                'bring_change_amount' => 0,
                'bring_change_amount_currency' => null,
                'order_note' => $note ?? '',
            ],
            loyaltyPointSettings: $this->businessSettingService->getValuesByTypes(types: OrderDetailsRewardsService::LOYALTY_POINT_SETTING_KEYS),
            coupon: null,
            shippingAddress: $address,
            billingAddress: null,
            inHouseAdmin: $this->adminService->find(id: CartService::IN_HOUSE_CART_SELLER_ID),
        );

        $this->referralCustomerService->updateWhere(['user_id' => $customer->id], ['is_used' => 1]);

        Cart::query()->whereIn('id', $previouslyChecked)->update(['is_checked' => 1]);

        $orderId = (int) $placement['order_ids'][0];

        $this->orderMetaService->create([
            'order_id' => $orderId,
            'quick_store_id' => $cart->quick_store_id,
            'service_zone_id' => $cart->quickStore->service_zone_id,
            'reservation_group' => $reservationGroup,
            'distance_km' => $quote['distance_km'],
            'delivery_fee' => $quote['delivery_fee'],
            'estimated_minutes' => $quote['delivery']['estimated_minutes'],
            'target_minutes' => $quote['delivery']['target_minutes'],
            'accept_deadline_at' => now()->addSeconds((int) config('quick_delivery.vendor_accept_seconds', 180)),
            'actor_type' => QuickOrderMetaService::ACTOR_CUSTOMER,
            'actor_id' => $customer->id,
        ]);

        $this->reservationService->attachToOrder($reservationGroup, $orderId);
        $this->quickCartService->clear($customer->id);

        return $orderId;
    }

    private function insertQuickCartRows(User $customer, QuickCart $cart): string
    {
        $cartGroupId = $customer->id.'-quick-'.Str::random(5).'-'.time();
        $shopName = $cart->quickStore->shop->name;

        $rows = $cart->items->map(function ($item) use ($customer, $cartGroupId, $shopName): array {
            $product = $item->product;
            $price = (float) $product->unit_price;

            return [
                'business_module' => 'retail',
                'customer_id' => $customer->id,
                'cart_group_id' => $cartGroupId,
                'product_id' => $product->id,
                'product_type' => $product->product_type,
                'choices' => '[]',
                'variations' => '[]',
                'variant' => null,
                'quantity' => $item->quantity,
                'price' => $price,
                'discount' => getProductPriceByType(product: $product, type: 'discounted_amount', result: 'value', price: $price),
                'is_checked' => 1,
                'slug' => $product->slug,
                'name' => $product->name,
                'thumbnail' => $product->thumbnail,
                'seller_id' => $product->user_id,
                'seller_is' => $product->added_by,
                'shop_info' => $shopName,
                'shipping_cost' => 0,
                'shipping_type' => '',
                'is_guest' => 0,
                'created_at' => now(),
                'updated_at' => now(),
            ];
        })->all();

        Cart::query()->insert($rows);

        return $cartGroupId;
    }

    private function requestCartState(User $customer, ShippingAddress $address): array
    {
        $state = new CheckoutCartStateRequestedEvent(
            customer: $customer,
            requestGuestId: null,
            checkoutSession: ['guest_id' => null, 'coupon_code' => null, 'address_id' => $address->id, 'billing_address_id' => null, 'order_note' => null],
            couponCode: null,
            shippingAddressId: $address->id,
            billingAddressId: null,
        );

        event($state);

        return $state->cartState;
    }

    private function withQuickDelivery(array $vendorCarts, string $cartGroupId, float $fee): array
    {
        if (count($vendorCarts) !== 1 || (string) $vendorCarts[array_key_first($vendorCarts)]['cart_group_id'] !== $cartGroupId) {
            throw new \RuntimeException('Quick checkout must resolve to exactly the quick cart group.');
        }

        $vendorCart = $vendorCarts[array_key_first($vendorCarts)];

        $oldShipping = (float) $vendorCart['shipping_cost'];
        $oldShippingDiscount = (float) $vendorCart['free_delivery_discount'];
        $shippingTax = (float) collect($vendorCart['applied_tax_cart_list'])->sum('applied_shipping_cost_tax');

        $vendorCart['applied_tax_cart_list'] = array_map(
            static fn (array $line): array => [...$line, 'applied_shipping_cost_tax' => 0, 'applied_shipping_cost_tax_ids' => []],
            $vendorCart['applied_tax_cart_list'],
        );
        $vendorCart['total_tax_amount'] = (float) $vendorCart['total_tax_amount'] - $shippingTax;
        $vendorCart['order_amount_with_tax'] = (float) $vendorCart['order_amount_with_tax'] - $oldShipping + $oldShippingDiscount - $shippingTax + $fee;
        $vendorCart['order_amount'] = (float) $vendorCart['order_amount'] - $oldShipping + $oldShippingDiscount + $fee;
        $vendorCart['grand_total'] = (float) $vendorCart['grand_total'] - $oldShipping + $fee;
        $vendorCart['shipping_cost'] = $fee;
        $vendorCart['is_shipping_free'] = 0;
        $vendorCart['free_delivery_discount'] = 0;
        $vendorCart['extra_discount_type'] = null;
        $vendorCart['free_delivery_bearer'] = null;

        return [$vendorCart];
    }

    private function withAdminCommissions(array $vendorCarts): array
    {
        foreach ($vendorCarts as $index => $vendorCart) {
            $vendorCarts[$index]['admin_commission'] = $this->orderPlacementService->calculateAdminCommission(
                groupCartItems: $vendorCart['cart_list'],
                coupon: null,
                couponDiscount: $vendorCart['coupon_discount'],
                seller: $vendorCart['seller_is'] == OrderService::SELLER_IS_SELLER ? $this->vendorService->find(id: $vendorCart['seller_id']) : null,
            );
        }

        return $vendorCarts;
    }

    private function hasProductFromAnotherSeller(QuickCart $cart): bool
    {
        $sellerId = $cart->quickStore->shop->seller_id;

        return $cart->items->contains(fn ($item) => $item->product->added_by !== 'seller' || (int) $item->product->user_id !== (int) $sellerId);
    }
}
