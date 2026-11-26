<?php

namespace App\Http\Resources\V6\Customer\Quick;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class OrderEventResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'event' => $this->event_type,
            'actor' => $this->actor_type,
            'note' => $this->note,
            'at' => $this->created_at,
        ];
    }
}
