<?php

namespace Modules\Wholesale\app\Http\Resources\V6;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class FulfilmentResource extends JsonResource
{
    public const AUDIENCE_ATTRIBUTE = 'wholesale_audience';

    public const AUDIENCE_CUSTOMER = 'customer';

    public function toArray(Request $request): array
    {
        $isCustomer = $request->attributes->get(self::AUDIENCE_ATTRIBUTE) === self::AUDIENCE_CUSTOMER;
        $pickup = $this->resource->relationLoaded('pickup') ? $this->pickup : null;

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'method' => $this->method,
            'status' => $this->status,
            'transporter_name' => $this->transporter_name,
            'driver_name' => $this->driver_name,
            'driver_phone' => $this->driver_phone,
            'vehicle_number' => $this->vehicle_number,
            'lr_number' => $this->lr_number,
            'dispatch_date' => $this->dispatch_date?->toDateString(),
            'expected_delivery_date' => $this->expected_delivery_date?->toDateString(),
            'transport_charges' => $this->transport_charges,
            'has_dispatch_document' => $this->getRawOriginal('dispatch_document_path') !== null,
            'awb_number' => $this->awb_number,
            'courier_name' => $this->courier_name,
            'tracking_url' => $this->tracking_url,
            'live_location' => false,
            'dispatched_at' => $this->dispatched_at?->toIso8601String(),
            'delivered_at' => $this->delivered_at?->toIso8601String(),
            'pickup' => $pickup === null ? null : [
                'id' => $pickup->id,
                'status' => $pickup->status,
                'warehouse_name' => $pickup->warehouse_name,
                'warehouse_address' => $pickup->warehouse_address,
                'contact_phone' => $pickup->contact_phone,
                'expires_at' => $pickup->expires_at?->toIso8601String(),
                'released_at' => $pickup->released_at?->toIso8601String(),
                'pickup_code' => $isCustomer && $pickup->status === 'ready' ? $pickup->pickup_code : null,
                'receiver_name' => $pickup->receiver_name,
            ],
            'timeline' => $this->when($this->resource->relationLoaded('events'), fn () => $this->events->map(fn ($event) => [
                'type' => $event->type,
                'status' => $event->status,
                'actor' => $event->actor_type,
                'note' => $event->note,
                'occurred_at' => $event->created_at?->toIso8601String(),
            ])->all()),
        ];
    }
}
