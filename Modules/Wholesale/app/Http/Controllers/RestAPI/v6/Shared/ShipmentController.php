<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Shared;

use App\Services\New\Auth\VendorAuthService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Resources\V6\FulfilmentResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;

class ShipmentController extends WholesaleApiController
{
    private const MIN_TOKEN_LENGTH = 30;

    public function __construct(
        private readonly FulfilmentService $fulfilmentService,
        private readonly VendorAuthService $vendorAuthService,
    ) {}

    public function show(Request $request, int $orderId): JsonResponse
    {
        $sellerId = $this->resolveSellerId($request);
        $customerId = $sellerId === null ? $this->resolveCustomerId($request) : null;

        if ($sellerId === null && $customerId === null) {
            return $this->responseFormatter(config: config('response.unauthorized_401'));
        }

        $order = $sellerId !== null
            ? $this->fulfilmentService->findOrderForSeller($orderId, $sellerId)
            : $this->fulfilmentService->findOrderForCustomer($orderId, $customerId);

        $fulfilment = $order === null ? null : $this->fulfilmentService->findBy(['order_id' => $order->id], ['pickup', 'events']);

        if ($fulfilment === null) {
            return $this->orderNotFound();
        }

        $request->attributes->set(FulfilmentResource::AUDIENCE_ATTRIBUTE, $sellerId !== null ? 'seller' : FulfilmentResource::AUDIENCE_CUSTOMER);

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new FulfilmentResource($fulfilment)]);
    }

    private function resolveSellerId(Request $request): ?int
    {
        $token = $this->bearer($request);

        if ($token === null || ! ctype_alnum($token) || strlen($token) < self::MIN_TOKEN_LENGTH) {
            return null;
        }

        $seller = $this->vendorAuthService->findByAccessToken($token);

        return $seller !== null && $this->vendorAuthService->accountStatusReason($seller) === null ? (int) $seller->id : null;
    }

    private function resolveCustomerId(Request $request): ?int
    {
        $token = $this->bearer($request);

        return $token !== null && ! ctype_alnum($token) ? auth('api')->id() : null;
    }

    private function bearer(Request $request): ?string
    {
        $segments = explode(' ', (string) $request->header('authorization'));

        return count($segments) === 2 && strtolower($segments[0]) === 'bearer' ? $segments[1] : null;
    }
}
