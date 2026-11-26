<?php

namespace App\Services\New\QuickDelivery\Rider;

use App\Events\Quick\RiderLocationUpdated;
use App\Models\DeliveryMan;
use App\Models\RiderLocation;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class RiderLocationService extends BaseService
{
    public function __construct(RiderLocation $riderLocation)
    {
        parent::__construct($riderLocation);
    }

    public function record(int $riderId, array $data, ?int $assignmentId = null, ?int $orderId = null): Model
    {
        $recordedAt = isset($data['recorded_at']) ? Carbon::parse($data['recorded_at']) : now();

        if ($recordedAt->isFuture()) {
            $recordedAt = now();
        }

        $location = $this->query()->create([
            'rider_id' => $riderId,
            'assignment_id' => $assignmentId,
            'order_id' => $orderId,
            'latitude' => $data['latitude'],
            'longitude' => $data['longitude'],
            'accuracy_m' => $data['accuracy'] ?? null,
            'heading' => $data['heading'] ?? null,
            'speed_kmh' => $data['speed'] ?? null,
            'recorded_at' => $recordedAt,
        ]);

        DeliveryMan::query()->whereKey($riderId)->update([
            'last_latitude' => $data['latitude'],
            'last_longitude' => $data['longitude'],
            'last_location_at' => $recordedAt,
        ]);

        if ($orderId !== null) {
            event(new RiderLocationUpdated($orderId, (float) $data['latitude'], (float) $data['longitude'], $recordedAt->toIso8601String()));
        }

        return $location;
    }

    public function findLatestForOrder(int $orderId, ?int $riderId = null): ?Model
    {
        return $this->query()
            ->where('order_id', $orderId)
            ->when($riderId !== null, fn ($query) => $query->where('rider_id', $riderId))
            ->orderByDesc('recorded_at')
            ->orderByDesc('id')
            ->first();
    }

    public function deleteOlderThan(int $days): int
    {
        return $this->query()->where('recorded_at', '<', now()->subDays($days))->delete();
    }
}
