<?php

namespace App\Http\Resources\V6\Vendor\Quick;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'order_id' => $this->order_id,
            'status' => $this->status,
            'order_amount' => $this->order?->order_amount,
            'payment_status' => $this->order?->payment_status,
            'item_count' => $this->order?->details?->sum('qty'),
            'delivery_fee' => $this->delivery_fee,
            'distance_km' => $this->distance_km,
            'estimated_minutes' => $this->estimated_minutes,
            'estimated_delivery_at' => $this->estimated_delivery_at,
            'accept_deadline_at' => $this->accept_deadline_at,
            'accepted_at' => $this->accepted_at,
            'ready_at' => $this->ready_at,
            'cancel_reason' => $this->cancel_reason,
            'placed_at' => $this->created_at,
        ];
    }
}
