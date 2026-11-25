<?php

namespace App\Http\Controllers\RestAPI\v6\Deliveryman\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Deliveryman\Rider\AvailabilityRequest;
use App\Models\DeliveryMan;
use App\Services\New\DeliveryManService;
use App\Services\New\QuickDelivery\Rider\RiderAssignmentService;
use App\Services\New\QuickDelivery\Rider\RiderLocationService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AvailabilityController extends BaseApiController
{
    public function __construct(
        private readonly DeliveryManService $deliveryManService,
        private readonly RiderAssignmentService $assignmentService,
        private readonly RiderLocationService $locationService,
    ) {}

    public function get(Request $request): JsonResponse
    {
        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => $this->payload($request->attributes->get('delivery_man')->fresh())],
        );
    }

    public function update(AvailabilityRequest $request): JsonResponse
    {
        $rider = $request->attributes->get('delivery_man');

        $this->deliveryManService->updateWhere(['id' => $rider->id], ['is_online' => $request->boolean('is_online') ? 1 : 0]);

        if ($request->filled('latitude')) {
            $this->locationService->record($rider->id, $request->only(['latitude', 'longitude']));
        }

        return $this->responseFormatter(
            config: config('response.data_updated'),
            content: ['data' => $this->payload($rider->fresh())],
        );
    }

    private function payload(DeliveryMan $rider): array
    {
        $active = $this->assignmentService->countActiveForRider($rider->id);
        $capacity = max(1, (int) $rider->quick_capacity);

        return [
            'is_online' => (bool) $rider->is_online,
            'quick_enabled' => (bool) $rider->quick_enabled,
            'capacity' => $capacity,
            'active_tasks' => $active,
            'can_receive_offers' => (bool) $rider->is_online && (bool) $rider->quick_enabled && $active < $capacity,
            'last_location_at' => $rider->last_location_at,
        ];
    }
}
