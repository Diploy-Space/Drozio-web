<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Shared;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\ResolvesWholesaleActor;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Resources\V6\GrnResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;
use Modules\Wholesale\app\Services\New\GrnService;

class GrnViewController extends WholesaleApiController
{
    use ResolvesWholesaleActor;

    public function __construct(
        private readonly FulfilmentService $fulfilmentService,
        private readonly GrnService $grnService,
    ) {}

    public function getList(Request $request, int $orderId): JsonResponse
    {
        $actor = $this->resolveActor($request);

        if ($actor === null) {
            return $this->responseFormatter(config: config('response.unauthorized_401'));
        }

        $order = $this->findActorOrder($this->fulfilmentService, $orderId, $actor);

        if ($order === null) {
            return $this->orderNotFound();
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => GrnResource::collection($this->grnService->getForOrder($order->id))]);
    }

    public function show(Request $request, int $grnId): JsonResponse
    {
        $actor = $this->resolveActor($request);

        if ($actor === null) {
            return $this->responseFormatter(config: config('response.unauthorized_401'));
        }

        $grn = $this->findVisibleGrn($grnId, $actor);

        return $grn === null
            ? $this->responseFormatter(config: config('response.not_found_404'))
            : $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new GrnResource($grn)]);
    }

    public function attachment(Request $request, int $grnId, int $attachmentId)
    {
        $actor = $this->resolveActor($request);

        if ($actor === null) {
            return $this->responseFormatter(config: config('response.unauthorized_401'));
        }

        $grn = $this->findVisibleGrn($grnId, $actor);

        return ($grn === null ? null : $this->grnService->streamAttachment($grn, $attachmentId))
            ?? $this->responseFormatter(config: config('response.not_found_404'));
    }

    private function findVisibleGrn(int $grnId, array $actor): ?object
    {
        $grn = $this->grnService->find($grnId);

        return $grn !== null && (int) $grn->{$actor['type'] === 'seller' ? 'seller_id' : 'customer_id'} === $actor['id'] ? $grn : null;
    }
}
