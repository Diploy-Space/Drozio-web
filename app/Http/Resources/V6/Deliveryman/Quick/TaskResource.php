<?php

namespace App\Http\Resources\V6\Deliveryman\Quick;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class TaskResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $order = $this->order;
        $meta = $this->orderMeta;
        $store = $meta?->quickStore;
        $address = $order?->shipping_address_data;
        $collectCash = $order?->payment_method === 'cash_on_delivery' && $order?->payment_status !== 'paid';

        return [
            'id' => $this->id,
            'order_id' => $this->order_id,
            'status' => $this->status,
            'order_status' => $meta?->status,
            'sequence' => $this->sequence,
            'expires_at' => $this->status === 'offered' ? $this->expires_at : null,
            'pickup' => [
                'store_name' => $store?->shop?->name,
                'address' => $store?->shop?->address,
                'latitude' => $store?->latitude,
                'longitude' => $store?->longitude,
                'distance_from_rider_km' => $this->distance_to_store_km,
            ],
            'dropoff' => [
                'name' => $address?->contact_person_name,
                'phone' => $this->status === 'offered' ? null : $address?->phone,
                'address' => $address?->address,
                'latitude' => is_numeric($address?->latitude ?? null) ? (float) $address->latitude : null,
                'longitude' => is_numeric($address?->longitude ?? null) ? (float) $address->longitude : null,
            ],
            'payout' => $order?->deliveryman_charge,
            'cash_to_collect' => $collectCash ? $order?->order_amount : 0,
            'item_count' => $order?->details?->sum('qty'),
            'timeline' => [
                'offered_at' => $this->offered_at,
                'responded_at' => $this->responded_at,
                'arrived_pickup_at' => $this->arrived_pickup_at,
                'picked_up_at' => $this->picked_up_at,
                'otp_verified_at' => $this->otp_verified_at,
                'delivered_at' => $this->delivered_at,
                'failed_at' => $this->failed_at,
            ],
            'failure_reason' => $this->failure_reason,
        ];
    }
}
