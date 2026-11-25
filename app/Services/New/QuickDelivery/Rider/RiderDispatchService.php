<?php

namespace App\Services\New\QuickDelivery\Rider;

use App\Models\DeliveryMan;
use App\Models\QuickOrderMeta;
use App\Models\RiderAssignment;
use App\Services\New\Platform\FeatureFlagService;
use App\Services\New\QuickDelivery\QuickDistanceService;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;

class RiderDispatchService
{
    public const FEATURE_FLAG = 'rider_assignment';

    private const LOOKBACK_HOURS = 24;

    public function __construct(
        private readonly RiderAssignmentService $assignmentService,
        private readonly QuickOrderMetaService $orderMetaService,
        private readonly QuickDistanceService $distanceService,
        private readonly FeatureFlagService $featureFlagService,
        private readonly RiderPushNotifier $pushNotifier,
    ) {}

    public function dispatchPending(): array
    {
        if (! $this->featureFlagService->isEnabled(self::FEATURE_FLAG)) {
            return ['expired' => 0, 'offered' => 0];
        }

        $expired = $this->assignmentService->expireStale();
        $offered = 0;

        $pending = QuickOrderMeta::query()
            ->with('quickStore')
            ->whereIn('status', [QuickOrderMeta::STATUS_ACCEPTED, QuickOrderMeta::STATUS_READY])
            ->where('created_at', '>=', now()->subHours(self::LOOKBACK_HOURS))
            ->whereDoesntHave('assignments', fn (Builder $assignments) => $assignments->where(fn (Builder $open) => $open
                ->whereNotNull('active_slot')
                ->orWhere(fn (Builder $live) => $live->where('status', RiderAssignment::STATUS_OFFERED)->where('expires_at', '>', now()))))
            ->get();

        foreach ($pending as $meta) {
            if ($this->offerNext($meta) !== null) {
                $offered++;
            }
        }

        return ['expired' => $expired, 'offered' => $offered];
    }

    public function offerNext(QuickOrderMeta $meta): ?RiderAssignment
    {
        $tried = $meta->assignments()->pluck('rider_id')->all();

        if (count($tried) >= (int) config('quick_delivery.rider_max_offers_per_order', 5)) {
            return null;
        }

        $store = $meta->quickStore;
        $candidate = $this->nearestAvailableRider($store->latitude, $store->longitude, $tried);

        if ($candidate === null) {
            return null;
        }

        $assignment = $this->assignmentService->create([
            'order_id' => $meta->order_id,
            'rider_id' => $candidate['rider']->id,
            'sequence' => count($tried) + 1,
            'distance_to_store_km' => $candidate['distance_km'],
            'expires_at' => now()->addSeconds((int) config('quick_delivery.rider_offer_ttl_seconds', 45)),
        ]);

        $this->orderMetaService->recordEvent($meta->order_id, 'rider_offered', QuickOrderMetaService::ACTOR_SYSTEM, null, null, ['sequence' => $assignment->sequence]);

        $this->pushNotifier->notify(
            $candidate['rider']->fcm_token,
            translate('New delivery offer'),
            translate('Quick delivery order #:order is waiting for you', ['order' => $meta->order_id]),
            $meta->order_id,
        );

        return $assignment;
    }

    public function nearestAvailableRider(float $storeLatitude, float $storeLongitude, array $excludeRiderIds = []): ?array
    {
        $radius = (float) config('quick_delivery.rider_search_radius_km', 5);
        $box = $this->distanceService->boundingBox($storeLatitude, $storeLongitude, $radius);

        $riders = DeliveryMan::query()
            ->where('is_active', 1)
            ->where('is_online', 1)
            ->where('quick_enabled', 1)
            ->where('last_location_at', '>=', now()->subSeconds((int) config('quick_delivery.rider_location_fresh_seconds', 300)))
            ->whereBetween('last_latitude', [$box['min_latitude'], $box['max_latitude']])
            ->whereBetween('last_longitude', [$box['min_longitude'], $box['max_longitude']])
            ->when($excludeRiderIds !== [], fn (Builder $query) => $query->whereNotIn('id', $excludeRiderIds))
            ->whereRaw('(select count(*) from drojio_rider_assignments a where a.rider_id = delivery_men.id and a.active_slot is not null) < greatest(delivery_men.quick_capacity, 1)')
            ->whereNotExists(fn ($query) => $query->select(DB::raw(1))
                ->from('drojio_rider_assignments as live')
                ->whereColumn('live.rider_id', 'delivery_men.id')
                ->where('live.status', RiderAssignment::STATUS_OFFERED)
                ->where('live.expires_at', '>', now()))
            ->get();

        $nearest = null;

        foreach ($riders as $rider) {
            $distance = $this->distanceService->kilometres($storeLatitude, $storeLongitude, (float) $rider->last_latitude, (float) $rider->last_longitude);

            if ($distance <= $radius && ($nearest === null || $distance < $nearest['distance_km'])) {
                $nearest = ['rider' => $rider, 'distance_km' => round($distance, 2)];
            }
        }

        return $nearest;
    }
}
