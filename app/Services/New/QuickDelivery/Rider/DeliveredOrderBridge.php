<?php

namespace App\Services\New\QuickDelivery\Rider;

use App\Http\Controllers\RestAPI\v6\Deliveryman\OrderProgressController;
use App\Http\Requests\Deliveryman\Order\StatusUpdateRequest;
use App\Models\DeliveryMan;
use App\Services\New\OrderService;

class DeliveredOrderBridge
{
    public function markDelivered(DeliveryMan $rider, int $orderId): bool
    {
        $request = StatusUpdateRequest::create('/', 'PUT', ['status' => OrderService::STATUS_DELIVERED]);
        $request->setContainer(app())->setRedirector(app('redirect'));
        $request->attributes->set('delivery_man', $rider);
        $request->validateResolved();

        $response = app(OrderProgressController::class)->updateStatus($request, (string) $orderId);

        return $response->getStatusCode() < 300
            && ($response->getData(true)['identical_code'] ?? null) === config('response.order_status_updated.identical_code');
    }
}
