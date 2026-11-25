<?php

namespace App\Http\Resources\V6\Customer\Creator;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class CreatorResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id,
            'handle' => $this->handle,
            'display_name' => $this->display_name,
            'bio' => $this->bio,
            'status' => $this->status,
            'follower_count' => $this->follower_count,
            'reel_count' => $this->reel_count,
            'is_following' => $this->resource->getAttribute('is_following'),
        ];
    }
}
