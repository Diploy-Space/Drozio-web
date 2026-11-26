<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Vendor;

use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Requests\Vendor\Fulfilment\LocalDispatchRequest;
use Modules\Wholesale\app\Http\Requests\Vendor\Fulfilment\SelectRequest;
use Modules\Wholesale\app\Http\Resources\V6\FulfilmentResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;
use Modules\Wholesale\app\Services\New\TransporterService;

class FulfilmentController extends WholesaleApiController
{
    public function __construct(
        private readonly FulfilmentService $fulfilmentService,
        private readonly TransporterService $transporterService,
    ) {}

    public function getOptions(Request $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForSeller($orderId, $this->sellerId($request));

        if ($order === null) {
            return $this->orderNotFound();
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => $this->fulfilmentService->getOptions($order)]);
    }

    public function select(SelectRequest $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForSeller($orderId, $this->sellerId($request));

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->fulfilmentService->select($order, $this->sellerId($request), $request->validated('method'));

        return $result['status']
            ? $this->responseFormatter(config: config('response.data_updated'), content: ['data' => new FulfilmentResource($result['fulfilment'])])
            : $this->reasonError($result['reason']);
    }

    public function getTransporters(Request $request): JsonResponse
    {
        $transporters = $this->transporterService->getAvailableForSeller($this->sellerId($request));

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => $transporters->map(fn ($item) => [
            'id' => $item->id,
            'name' => $item->name,
            'phone' => $item->phone,
            'coverage' => $item->coverage,
        ])->all()]);
    }

    public function localDispatch(LocalDispatchRequest $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForSeller($orderId, $this->sellerId($request));

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->fulfilmentService->dispatchLocal($order, $this->sellerId($request), $request->validated(), $request->file('dispatch_document'));

        return $result['status']
            ? $this->responseFormatter(config: config('response.data_updated'), content: ['data' => new FulfilmentResource($result['fulfilment']->load('events'))])
            : $this->reasonError($result['reason']);
    }

    public function dispatchDocument(Request $request, int $orderId)
    {
        $fulfilment = $this->fulfilmentService->findBy(['order_id' => $orderId, 'seller_id' => $this->sellerId($request)]);

        return ($fulfilment === null ? null : $this->fulfilmentService->streamDispatchDocument($fulfilment))
            ?? $this->responseFormatter(config: config('response.not_found_404'));
    }
}
