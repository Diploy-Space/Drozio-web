<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Shared;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\ResolvesWholesaleActor;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Resources\V6\FulfilmentResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;

class ShipmentController extends WholesaleApiController
{
    use ResolvesWholesaleActor;

    public function __construct(private readonly FulfilmentService $fulfilmentService) {}

    public function show(Request $request, int $orderId): JsonResponse
    {
        $actor = $this->resolveActor($request);

        if ($actor === null) {
            return $this->responseFormatter(config: config('response.unauthorized_401'));
        }

        $order = $this->findActorOrder($this->fulfilmentService, $orderId, $actor);
        $fulfilment = $order === null ? null : $this->fulfilmentService->findBy(['order_id' => $order->id], ['pickup', 'events']);

        if ($fulfilment === null) {
            return $this->orderNotFound();
        }

        $request->attributes->set(FulfilmentResource::AUDIENCE_ATTRIBUTE, $actor['type']);

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new FulfilmentResource($fulfilment)]);
    }
}
