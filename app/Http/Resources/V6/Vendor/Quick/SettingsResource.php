<?php

namespace App\Http\Resources\V6\Vendor\Quick;

use App\Services\New\QuickDelivery\QuickServiceZoneService;
use App\Services\New\QuickDelivery\QuickStoreService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SettingsResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $zone = app(QuickServiceZoneService::class)->resolveForStore($this->serviceZone);

        return [
            'store_id' => $this->id,
            'is_enabled_by_admin' => $this->is_enabled,
            'is_accepting_orders' => $this->is_accepting_orders,
            'is_open_now' => app(QuickStoreService::class)->isOpenNow($this->resource),
            'opens_at' => $this->opens_at ? substr($this->opens_at, 0, 5) : null,
            'closes_at' => $this->closes_at ? substr($this->closes_at, 0, 5) : null,
            'prep_time_minutes' => $this->prep_time_minutes,
            'zone' => [
                'name' => $zone->name,
                'opens_at' => substr((string) $zone->opens_at, 0, 5),
                'closes_at' => substr((string) $zone->closes_at, 0, 5),
                'radius_km' => $this->radius_km ?? $zone->radius_km,
                'delivery_target_minutes' => $zone->delivery_target_minutes,
            ],
        ];
    }
}
