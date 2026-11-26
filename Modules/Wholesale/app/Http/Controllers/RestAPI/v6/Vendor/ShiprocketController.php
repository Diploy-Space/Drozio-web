<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Vendor;

use Illuminate\Http\JsonResponse;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Requests\Vendor\Shiprocket\BookRequest;
use Modules\Wholesale\app\Http\Requests\Vendor\Shiprocket\QuoteRequest;
use Modules\Wholesale\app\Http\Resources\V6\FulfilmentResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;

class ShiprocketController extends WholesaleApiController
{
    public function __construct(private readonly FulfilmentService $fulfilmentService) {}

    public function quote(QuoteRequest $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForSeller($orderId, $this->sellerId($request));

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->fulfilmentService->quoteShiprocket($order, $request->validated());

        return $result['status']
            ? $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => $result['quote']])
            : $this->reasonError($result['reason']);
    }

    public function book(BookRequest $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForSeller($orderId, $this->sellerId($request));

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->fulfilmentService->bookShiprocket($order, $this->sellerId($request), $request->validated());

        return $result['status']
            ? $this->responseFormatter(config: config('response.created_201'), content: ['data' => new FulfilmentResource($result['fulfilment']->load('events'))])
            : $this->reasonError($result['reason']);
    }
}
