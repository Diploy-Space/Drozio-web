<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Vendor;

use Illuminate\Http\JsonResponse;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Requests\Vendor\WarehousePickup\ReleaseRequest;
use Modules\Wholesale\app\Http\Requests\Vendor\WarehousePickup\ScheduleRequest;
use Modules\Wholesale\app\Http\Resources\V6\FulfilmentResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;
use Modules\Wholesale\app\Services\New\WarehousePickupService;

class WarehousePickupController extends WholesaleApiController
{
    public function __construct(
        private readonly FulfilmentService $fulfilmentService,
        private readonly WarehousePickupService $pickupService,
    ) {}

    public function schedule(ScheduleRequest $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForSeller($orderId, $this->sellerId($request));

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->pickupService->schedule($order, $this->sellerId($request), $request->validated());

        return $result['status']
            ? $this->responseFormatter(config: config('response.created_201'), content: ['data' => new FulfilmentResource($result['fulfilment']->load(['pickup', 'events']))])
            : $this->reasonError($result['reason']);
    }

    public function release(ReleaseRequest $request, int $orderId, int $pickupId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForSeller($orderId, $this->sellerId($request));

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->pickupService->release($order, $this->sellerId($request), $pickupId, $request->validated('code'), $request->safe()->only(['receiver_name', 'receiver_phone']));

        if (! $result['status']) {
            return $this->reasonError($result['reason']);
        }

        $fulfilment = $this->fulfilmentService->find($result['pickup']->fulfilment_id, ['pickup', 'events']);

        return $this->responseFormatter(config: config('response.data_updated'), content: ['data' => new FulfilmentResource($fulfilment)]);
    }
}
