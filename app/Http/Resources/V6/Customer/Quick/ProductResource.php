<?php

namespace App\Http\Resources\V6\Customer\Quick;

use App\Http\Resources\V6\Customer\ProductResource as RetailProductResource;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProductResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            ...(new RetailProductResource($this->product))->toArray($request),
            'quick' => [
                'inventory_id' => $this->id,
                'store_id' => $this->quick_store_id,
                'available_quantity' => $this->availableQuantity(),
            ],
        ];
    }
}
