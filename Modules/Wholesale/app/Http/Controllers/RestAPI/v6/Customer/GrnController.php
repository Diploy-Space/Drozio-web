<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Customer;

use Illuminate\Http\JsonResponse;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\WholesaleApiController;
use Modules\Wholesale\app\Http\Requests\Customer\Grn\CreateRequest;
use Modules\Wholesale\app\Http\Requests\Customer\Grn\DisputeRequest;
use Modules\Wholesale\app\Http\Resources\V6\GrnResource;
use Modules\Wholesale\app\Services\New\FulfilmentService;
use Modules\Wholesale\app\Services\New\GrnService;

class GrnController extends WholesaleApiController
{
    public function __construct(
        private readonly FulfilmentService $fulfilmentService,
        private readonly GrnService $grnService,
    ) {}

    public function create(CreateRequest $request, int $orderId): JsonResponse
    {
        $order = $this->fulfilmentService->findOrderForCustomer($orderId, (int) auth('api')->id());

        if ($order === null) {
            return $this->orderNotFound();
        }

        $result = $this->grnService->create($order, (int) auth('api')->id(), $request->validated(), $request->file('attachments', []));

        return $this->answer($result, 'response.created_201');
    }

    public function submit(int $grnId): JsonResponse
    {
        $grn = $this->ownGrn($grnId);

        return $grn === null ? $this->responseFormatter(config: config('response.not_found_404')) : $this->answer($this->grnService->submit($grn), 'response.data_updated');
    }

    public function dispute(DisputeRequest $request, int $grnId): JsonResponse
    {
        $grn = $this->ownGrn($grnId);

        return $grn === null
            ? $this->responseFormatter(config: config('response.not_found_404'))
            : $this->answer($this->grnService->raiseDispute($grn, (int) auth('api')->id(), $request->validated('reason')), 'response.created_201');
    }

    private function ownGrn(int $grnId): ?object
    {
        $grn = $this->grnService->find($grnId);

        return $grn !== null && (int) $grn->customer_id === (int) auth('api')->id() ? $grn : null;
    }

    private function answer(array $result, string $success): JsonResponse
    {
        return $result['status']
            ? $this->responseFormatter(config: config($success), content: ['data' => new GrnResource($result['grn'])])
            : $this->reasonError($result['reason']);
    }
}
