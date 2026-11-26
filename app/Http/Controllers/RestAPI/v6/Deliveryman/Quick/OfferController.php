<?php

namespace App\Http\Controllers\RestAPI\v6\Deliveryman\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Deliveryman\Rider\RejectOfferRequest;
use App\Http\Resources\V6\Deliveryman\Quick\TaskResource;
use App\Services\New\QuickDelivery\Rider\RiderAssignmentService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OfferController extends BaseApiController
{
    private const RELATIONS = ['order.details', 'orderMeta.quickStore.shop'];

    public function __construct(private readonly RiderAssignmentService $assignmentService) {}

    public function getList(Request $request): JsonResponse
    {
        $offers = $this->assignmentService->getLiveOffers($request->attributes->get('delivery_man')->id, self::RELATIONS);

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => TaskResource::collection($offers)],
        );
    }

    public function accept(Request $request, int $offerId): JsonResponse
    {
        $result = $this->assignmentService->accept($offerId, $request->attributes->get('delivery_man')->id);

        if (! $result['status']) {
            return $this->responseFormatter(
                config: config('response.unprocessable_entity_422'),
                errors: [['error_code' => $result['reason'], 'message' => $this->reasonMessage($result['reason'])]],
            );
        }

        return $this->responseFormatter(
            config: config('response.data_updated'),
            content: ['data' => new TaskResource($result['assignment']->load(self::RELATIONS))],
        );
    }

    public function reject(RejectOfferRequest $request, int $offerId): JsonResponse
    {
        $rejected = $this->assignmentService->reject($offerId, $request->attributes->get('delivery_man')->id, $request->input('reason'));

        if (! $rejected) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.data_updated'));
    }

    private function reasonMessage(string $reason): string
    {
        return match ($reason) {
            RiderAssignmentService::REASON_EXPIRED => translate('This offer has expired'),
            RiderAssignmentService::REASON_AT_CAPACITY => translate('You already have the maximum number of active deliveries'),
            RiderAssignmentService::REASON_ORDER_UNAVAILABLE => translate('This order is no longer available'),
            RiderAssignmentService::REASON_TAKEN => translate('This order was taken by another rider'),
            default => translate('Offer not found'),
        };
    }
}
