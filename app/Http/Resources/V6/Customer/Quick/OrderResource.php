<?php

namespace App\Http\Resources\V6\Customer\Quick;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->order_id,
            'status' => $this->status,
            'store' => [
                'id' => $this->quick_store_id,
                'name' => $this->quickStore?->shop?->name,
            ],
            'order_amount' => $this->order?->order_amount,
            'payment_method' => $this->order?->payment_method,
            'payment_status' => $this->order?->payment_status,
            'delivery_fee' => $this->delivery_fee,
            'distance_km' => $this->distance_km,
            'delivery' => [
                'estimated_minutes' => $this->estimated_minutes,
                'target_minutes' => $this->target_minutes,
                'estimated_delivery_at' => $this->estimated_delivery_at,
            ],
            'accepted_at' => $this->accepted_at,
            'ready_at' => $this->ready_at,
            'delivered_at' => $this->delivered_at,
            'cancelled_at' => $this->cancelled_at,
            'cancel_reason' => $this->cancel_reason,
            'refund_required' => $this->refund_required,
            'can_cancel' => in_array($this->status, ['placed', 'accepted'], true),
            'delivery_code' => in_array($this->status, ['accepted', 'ready', 'dispatched'], true) ? $this->order?->verification_code : null,
            'rider' => $this->whenLoaded('assignments', function () {
                $active = $this->assignments->first(fn ($assignment) => $assignment->isActive());

                return $active === null ? null : [
                    'name' => $active->rider?->f_name,
                    'phone' => $active->rider?->full_phone ?? $active->rider?->phone,
                ];
            }),
            'placed_at' => $this->created_at,
        ];
    }
}
