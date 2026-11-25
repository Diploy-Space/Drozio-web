<?php

namespace App\Http\Controllers\RestAPI\v6\Shared;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Services\New\Auth\DeliverymanAuthService;
use App\Services\New\Auth\VendorAuthService;
use App\Services\New\OrderEventService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderEventController extends BaseApiController
{
    private const MIN_TOKEN_LENGTH = 30;

    public function __construct(
        private readonly OrderEventService $orderEventService,
        private readonly VendorAuthService $vendorAuthService,
        private readonly DeliverymanAuthService $deliverymanAuthService,
    ) {}

    public function getEvents(Request $request, int $orderId): JsonResponse
    {
        $actor = $this->resolveActor($request);

        if ($actor === null) {
            return $this->responseFormatter(config: config('response.unauthorized_401'));
        }

        $order = $this->orderEventService->findAuthorizedOrder($orderId, $actor['type'], $actor['id']);

        if ($order === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => [
                'order_id' => $order->id,
                'order_status' => $order->order_status,
                'events' => $this->orderEventService->getTimeline($order, $actor['type']),
            ]],
        );
    }

    private function resolveActor(Request $request): ?array
    {
        $header = explode(' ', (string) $request->header('authorization'));
        $raw = count($header) === 2 && strtolower($header[0]) === 'bearer' ? $header[1] : null;

        if ($raw === null) {
            return null;
        }

        if (! ctype_alnum($raw)) {
            $customer = auth('api')->user();

            return $customer === null ? null : ['type' => OrderEventService::ACTOR_CUSTOMER, 'id' => (int) $customer->id];
        }

        $token = $this->bearerToken($request);

        if ($token === null) {
            return null;
        }

        $seller = $this->vendorAuthService->findByAccessToken($token);

        if ($seller !== null && $this->vendorAuthService->accountStatusReason($seller) === null) {
            return ['type' => OrderEventService::ACTOR_VENDOR, 'id' => (int) $seller->id];
        }

        $rider = $this->deliverymanAuthService->findByAccessToken($token);

        if ($rider !== null && $this->deliverymanAuthService->accountStatusReason($rider) === null) {
            return ['type' => OrderEventService::ACTOR_DELIVERY_MAN, 'id' => (int) $rider->id];
        }

        return null;
    }

    private function bearerToken(Request $request): ?string
    {
        $segments = explode(' ', (string) $request->header('authorization'));

        if (count($segments) !== 2 || strtolower($segments[0]) !== 'bearer') {
            return null;
        }

        return strlen($segments[1]) >= self::MIN_TOKEN_LENGTH && ctype_alnum($segments[1]) ? $segments[1] : null;
    }
}
