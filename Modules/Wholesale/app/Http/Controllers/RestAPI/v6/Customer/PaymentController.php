<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Customer;

use Illuminate\Http\JsonResponse;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Requests\Customer\Payment\SubmitRequest;
use Modules\Wholesale\app\Http\Resources\V6\PaymentEvidenceResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;
use Modules\Wholesale\app\Services\New\PaymentService;

class PaymentController extends WholesaleApiController
{
    public function __construct(
        private readonly FulfilmentService $fulfilmentService,
        private readonly PaymentService $paymentService,
    ) {}

    public function getPlan(int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForCustomer($orderId, (int) auth('api')->id());

        if ($order === null) {
            return $this->orderNotFound();
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => $this->paymentService->getPlan($order) + [
            'history' => PaymentEvidenceResource::collection($this->paymentService->getForOrder($order->id)),
        ]]);
    }

    public function submit(SubmitRequest $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForCustomer($orderId, (int) auth('api')->id());

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->paymentService->submit($order, (int) auth('api')->id(), $request->validated(), $request->file('receipt'));

        return $result['status']
            ? $this->responseFormatter(config: config('response.created_201'), content: ['data' => new PaymentEvidenceResource($result['evidence']->refresh())])
            : $this->reasonError($result['reason']);
    }

    public function receipt(int $orderId, int $evidenceId)
    {
        $evidence = $this->paymentService->find($evidenceId);
        $isOwn = $evidence !== null && (int) $evidence->order_id === $orderId && (int) $evidence->customer_id === (int) auth('api')->id();

        return ($isOwn ? $this->paymentService->streamReceipt($evidence) : null)
            ?? $this->responseFormatter(config: config('response.not_found_404'));
    }
}
