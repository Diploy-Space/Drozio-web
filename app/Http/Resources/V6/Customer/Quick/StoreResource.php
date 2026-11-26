<?php

namespace App\Http\Resources\V6\Customer\Quick;

use App\Services\New\QuickDelivery\QuickServiceZoneService;
use App\Services\New\QuickDelivery\QuickStoreService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class StoreResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $service = app(QuickStoreService::class);
        $zone = $this->resource->getAttribute('effective_zone') ?? app(QuickServiceZoneService::class)->resolveForStore($this->serviceZone);
        $distance = $this->resource->getAttribute('distance_km');

        return [
            'id' => $this->id,
            'shop_id' => $this->shop_id,
            'name' => $this->shop?->name,
            'image_full_url' => $this->shop?->image_full_url,
            'address' => $this->shop?->address,
            'latitude' => $this->latitude,
            'longitude' => $this->longitude,
            'pincode' => $this->pincode,
            'is_open' => $service->isOpenNow($this->resource),
            'is_accepting_orders' => $this->is_accepting_orders,
            'distance_km' => $distance,
            'delivery' => $service->estimateDeliveryMinutes($this->resource, $distance),
            'operating_hours' => [
                'opens_at' => substr((string) ($this->opens_at ?: $zone->opens_at), 0, 5),
                'closes_at' => substr((string) ($this->closes_at ?: $zone->closes_at), 0, 5),
                'timezone' => $zone->timezone,
            ],
            'min_order_amount' => $zone->min_order_amount,
        ];
    }
}
