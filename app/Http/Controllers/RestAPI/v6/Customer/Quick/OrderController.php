<?php

namespace App\Http\Controllers\RestAPI\v6\Customer\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Customer\Quick\CancelOrderRequest;
use App\Http\Requests\Customer\Quick\PlaceOrderRequest;
use App\Http\Resources\V6\Customer\Quick\OrderEventResource;
use App\Http\Resources\V6\Customer\Quick\OrderResource;
use App\Models\QuickOrderMeta;
use App\Services\New\QuickDelivery\QuickCartService;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use App\Services\New\QuickDelivery\QuickOrderPlacementService;
use App\Services\New\QuickDelivery\QuickServiceZoneService;
use App\Services\New\QuickDelivery\QuickDistanceService;
use App\Services\New\QuickDelivery\Rider\RiderLocationService;
use App\Services\New\ShippingAddressService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends BaseApiController
{
    private const DETAIL_RELATIONS = ['order', 'quickStore.shop', 'assignments.rider'];

    public function __construct(
        private readonly QuickOrderPlacementService $placementService,
        private readonly QuickOrderMetaService $orderMetaService,
        private readonly QuickCartService $quickCartService,
        private readonly ShippingAddressService $shippingAddressService,
        private readonly RiderLocationService $riderLocationService,
        private readonly QuickDistanceService $distanceService,
        private readonly QuickServiceZoneService $zoneService,
    ) {}

    public function place(PlaceOrderRequest $request): JsonResponse
    {
        $customer = $request->user('api');
        $cart = $this->quickCartService->findBy(['customer_id' => $customer->id]);

        if ($cart === null || $cart->items->isEmpty()) {
            return $this->unprocessable('quick_cart_empty', translate('Your quick cart is empty'));
        }

        $address = $this->shippingAddressService->findBy(['id' => $request->integer('address_id'), 'customer_id' => $customer->id]);

        if ($address === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $result = $this->placementService->place($customer, $cart, $address, $request->input('order_note'));

        if (! $result['status']) {
            return $this->unprocessable($result['reason'], $this->reasonMessage($result['reason']), ['quote' => $result['quote'] ?? null]);
        }

        $meta = $this->orderMetaService->findForCustomer($result['order_id'], $customer->id, self::DETAIL_RELATIONS);

        return $this->responseFormatter(
            config: config('response.order_placed'),
            content: ['data' => new OrderResource($meta)],
        );
    }

    public function getList(Request $request): JsonResponse
    {
        $args = $this->listArgs($request, maxLimit: 50);

        $orders = $this->orderMetaService->getListForCustomer($request->user('api')->id, $args['limit'], $args['offset'], self::DETAIL_RELATIONS);

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: [
                'data' => OrderResource::collection($orders),
                'pagination' => $this->paginateFormatter($orders),
            ],
        );
    }

    public function find(Request $request, int $orderId): JsonResponse
    {
        $meta = $this->orderMetaService->findForCustomer($orderId, $request->user('api')->id, self::DETAIL_RELATIONS);

        if ($meta === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new OrderResource($meta)]);
    }

    public function getTimeline(Request $request, int $orderId): JsonResponse
    {
        $meta = $this->orderMetaService->findForCustomer($orderId, $request->user('api')->id);

        if ($meta === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => OrderEventResource::collection($this->orderMetaService->getTimeline($orderId))],
        );
    }

    public function getLiveLocation(Request $request, int $orderId): JsonResponse
    {
        $meta = $this->orderMetaService->findForCustomer($orderId, $request->user('api')->id, ['order', 'quickStore.serviceZone', 'assignments.rider']);

        if ($meta === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $active = $meta->assignments->first(fn ($assignment) => $assignment->isActive());
        $location = $meta->status === 'dispatched' && $active !== null
            ? $this->riderLocationService->findLatestForOrder($orderId, $active->rider_id)
            : null;

        if ($location === null) {
            return $this->unprocessable('rider_location_unavailable', translate('Live tracking is available once your rider has picked up the order'));
        }

        $address = $meta->order?->shipping_address_data;
        $minutes = null;

        if ($this->distanceService->isValidCoordinate($address?->latitude ?? null, $address?->longitude ?? null)) {
            $zone = $this->zoneService->resolveForStore($meta->quickStore->serviceZone);
            $km = $this->distanceService->kilometres($location->latitude, $location->longitude, (float) $address->latitude, (float) $address->longitude);
            $minutes = (int) ceil($km * $zone->minutes_per_km);
        }

        $age = max(0, (int) $location->recorded_at->diffInSeconds(now()));

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => [
                'order_id' => $orderId,
                'rider' => ['name' => $active->rider?->f_name],
                'latitude' => $location->latitude,
                'longitude' => $location->longitude,
                'heading' => $location->heading,
                'recorded_at' => $location->recorded_at,
                'age_seconds' => $age,
                'is_stale' => $age > 60,
                'estimated_minutes_to_you' => $minutes,
            ]],
        );
    }

    public function cancel(CancelOrderRequest $request, int $orderId): JsonResponse
    {
        $customer = $request->user('api');
        $meta = $this->orderMetaService->findForCustomer($orderId, $customer->id, ['order']);

        if ($meta === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        if (! $this->orderMetaService->canCustomerCancel($meta)) {
            return $this->unprocessable('quick_order_not_cancellable', translate('This order can no longer be cancelled'));
        }

        $updated = $this->orderMetaService->transition(
            orderId: $orderId,
            to: QuickOrderMeta::STATUS_CANCELLED,
            actorType: QuickOrderMetaService::ACTOR_CUSTOMER,
            actorId: $customer->id,
            note: $request->input('reason'),
            isPaid: $meta->order?->payment_status === 'paid',
        );

        if ($updated === null) {
            return $this->unprocessable('quick_order_not_cancellable', translate('This order can no longer be cancelled'));
        }

        return $this->responseFormatter(
            config: config('response.order_canceled'),
            content: ['data' => new OrderResource($updated->load(self::DETAIL_RELATIONS))],
        );
    }

    private function unprocessable(string $code, string $message, array $extra = []): JsonResponse
    {
        return $this->responseFormatter(
            config: config('response.unprocessable_entity_422'),
            content: $extra === [] ? null : $extra,
            errors: [['error_code' => $code, 'message' => $message]],
        );
    }

    private function reasonMessage(string $reason): string
    {
        return match ($reason) {
            QuickOrderPlacementService::REASON_NOT_PLACEABLE => translate('Your quick cart cannot be placed. Check the quote for details'),
            QuickOrderPlacementService::REASON_ADDRESS_WITHOUT_LOCATION => translate('The selected address has no map location'),
            QuickOrderPlacementService::REASON_STOCK_LIMITED => translate('Sorry stock is limited'),
            QuickOrderPlacementService::REASON_PRODUCT_NOT_SOLD_BY_STORE => translate('A product in your cart is not sold by this store'),
            default => translate('We could not place your order. Please try again'),
        };
    }
}
