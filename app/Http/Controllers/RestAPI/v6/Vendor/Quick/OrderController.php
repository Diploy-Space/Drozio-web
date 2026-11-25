<?php

namespace App\Http\Controllers\RestAPI\v6\Vendor\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Vendor\Quick\RejectRequest;
use App\Http\Resources\V6\Vendor\Quick\OrderResource;
use App\Models\QuickOrderMeta;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use App\Services\New\QuickDelivery\QuickStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class OrderController extends BaseApiController
{
    public function __construct(
        private readonly QuickOrderMetaService $orderMetaService,
        private readonly QuickStoreService $quickStoreService,
    ) {}

    public function getList(Request $request): JsonResponse
    {
        $store = $this->resolveStore($request);

        if ($store === null) {
            return $this->notEnrolled();
        }

        $args = $this->listArgs($request, maxLimit: 100);
        $status = $request->query('status');
        $filters = ['quick_store_id' => $store->id];

        if (in_array($status, [QuickOrderMeta::STATUS_PLACED, QuickOrderMeta::STATUS_ACCEPTED, QuickOrderMeta::STATUS_READY, QuickOrderMeta::STATUS_DISPATCHED, QuickOrderMeta::STATUS_DELIVERED, QuickOrderMeta::STATUS_CANCELLED, QuickOrderMeta::STATUS_REJECTED], true)) {
            $filters['status'] = $status;
        }

        $orders = $this->orderMetaService->getList(
            dataLimit: $args['limit'],
            page: $args['offset'],
            relations: ['order.details', 'assignments.rider'],
            filters: $filters,
        );

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: [
                'data' => OrderResource::collection($orders),
                'params' => $this->paramsFormatter(['status' => $filters['status'] ?? null]),
                'pagination' => $this->paginateFormatter($orders),
            ],
        );
    }

    public function accept(Request $request, int $orderId): JsonResponse
    {
        return $this->move($request, $orderId, QuickOrderMeta::STATUS_ACCEPTED);
    }

    public function reject(RejectRequest $request, int $orderId): JsonResponse
    {
        return $this->move($request, $orderId, QuickOrderMeta::STATUS_REJECTED, $request->input('reason'));
    }

    public function ready(Request $request, int $orderId): JsonResponse
    {
        return $this->move($request, $orderId, QuickOrderMeta::STATUS_READY);
    }

    private function move(Request $request, int $orderId, string $to, ?string $note = null): JsonResponse
    {
        $store = $this->resolveStore($request);

        if ($store === null) {
            return $this->notEnrolled();
        }

        $meta = $this->orderMetaService->findBy(['order_id' => $orderId, 'quick_store_id' => $store->id], ['order']);

        if ($meta === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $updated = $this->orderMetaService->transition(
            orderId: $orderId,
            to: $to,
            actorType: QuickOrderMetaService::ACTOR_VENDOR,
            actorId: (int) $request->attributes->get('seller')->id,
            note: $note,
            isPaid: $meta->order?->payment_status === 'paid',
        );

        if ($updated === null) {
            return $this->responseFormatter(
                config: config('response.unprocessable_entity_422'),
                errors: [['error_code' => 'quick_order_invalid_transition', 'message' => translate('This order cannot move to that status from its current status')]],
            );
        }

        return $this->responseFormatter(
            config: config('response.data_updated'),
            content: ['data' => new OrderResource($updated->load(['order.details', 'assignments.rider']))],
        );
    }

    private function resolveStore(Request $request): ?object
    {
        $shopId = $request->attributes->get('seller')->shop?->id;

        return $shopId === null ? null : $this->quickStoreService->findBy(['shop_id' => $shopId], []);
    }

    private function notEnrolled(): JsonResponse
    {
        return $this->responseFormatter(
            config: config('response.not_found_404'),
            errors: [['error_code' => 'quick_store_not_enrolled', 'message' => translate('Your shop is not enrolled in quick delivery')]],
        );
    }
}
