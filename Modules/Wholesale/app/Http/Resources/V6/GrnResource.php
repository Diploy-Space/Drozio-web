<?php

namespace Modules\Wholesale\app\Http\Resources\V6;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class GrnResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'grn_number' => $this->grn_number,
            'order_id' => $this->order_id,
            'status' => $this->status,
            'warehouse_name' => $this->warehouse_name,
            'receiver_name' => $this->receiver_name,
            'receiver_phone' => $this->receiver_phone,
            'received_at' => $this->received_at?->toIso8601String(),
            'remarks' => $this->remarks,
            'submitted_at' => $this->submitted_at?->toIso8601String(),
            'verified_at' => $this->verified_at?->toIso8601String(),
            'verification_note' => $this->verification_note,
            'adjustment_reference' => $this->adjustment_reference,
            'items' => $this->items->map(fn ($item) => $item->only(['order_detail_id', 'product_id', 'dispatched_qty', 'received_qty', 'accepted_qty', 'shortage_qty', 'damaged_qty', 'rejected_qty', 'remarks']))->all(),
            'attachments' => $this->resource->relationLoaded('attachments') ? $this->attachments->map(fn ($file) => $file->only(['id', 'original_name', 'mime_type']))->all() : [],
            'disputes' => $this->disputes->map(fn ($dispute) => $dispute->only(['id', 'reason', 'status', 'resolution_note', 'adjustment_reference']))->all(),
        ];
    }
}
