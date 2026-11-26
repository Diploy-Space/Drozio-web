<?php

namespace App\Http\Resources\V6\Customer\Quick;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CartResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'store' => [
                'id' => $this->quickStore->id,
                'name' => $this->quickStore->shop?->name,
            ],
            'items' => $this->items->map(fn ($item) => [
                'item_id' => $item->id,
                'product_id' => $item->product_id,
                'name' => $item->product?->name,
                'thumbnail_full_url' => $item->product?->thumbnail_full_url,
                'unit_price' => $item->product?->unit_price,
                'quantity' => $item->quantity,
            ])->values(),
            'item_count' => $this->items->sum('quantity'),
        ];
    }
}
