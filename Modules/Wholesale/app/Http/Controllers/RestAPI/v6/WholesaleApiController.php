<?php

namespace Modules\Wholesale\app\Http\Controllers\RestAPI\v6;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\Wholesale\app\Services\New\FulfilmentService;
use Modules\Wholesale\app\Services\New\WarehousePickupService;

abstract class WholesaleApiController extends BaseApiController
{
    protected function sellerId(Request $request): int
    {
        return (int) $request->attributes->get('seller')->id;
    }

    protected function orderNotFound(): JsonResponse
    {
        return $this->responseFormatter(config: config('response.not_found_404'), errors: [['error_code' => 'wholesale_order_not_found', 'message' => translate('Wholesale order not found')]]);
    }

    protected function reasonError(string $reason): JsonResponse
    {
        $message = match ($reason) {
            FulfilmentService::REASON_ORDER_NOT_READY => translate('The order must be confirmed before it can be fulfilled'),
            FulfilmentService::REASON_METHOD_DISABLED => translate('This fulfilment method is not available'),
            FulfilmentService::REASON_ALREADY_DISPATCHED => translate('This order has already been dispatched'),
            FulfilmentService::REASON_UNKNOWN_TRANSPORTER => translate('This transporter is not available'),
            FulfilmentService::REASON_SHIPROCKET_FAILED => translate('Shiprocket could not complete this request. Check the delivery address and parcel details'),
            WarehousePickupService::REASON_ALREADY_SCHEDULED => translate('Pickup is already scheduled for this order'),
            WarehousePickupService::REASON_NO_WAREHOUSE => translate('A warehouse name and address are required'),
            WarehousePickupService::REASON_NOT_FOUND => translate('Pickup not found for this order'),
            WarehousePickupService::REASON_ALREADY_RELEASED => translate('These goods have already been released'),
            WarehousePickupService::REASON_EXPIRED => translate('This pickup has expired'),
            WarehousePickupService::REASON_LOCKED => translate('Too many wrong codes. Ask support to unlock this pickup'),
            WarehousePickupService::REASON_CODE_MISMATCH => translate('The pickup code does not match'),
            default => translate('This request could not be completed'),
        };

        return $this->responseFormatter(config: config('response.unprocessable_entity_422'), errors: [['error_code' => $reason, 'message' => $message]]);
    }
}
