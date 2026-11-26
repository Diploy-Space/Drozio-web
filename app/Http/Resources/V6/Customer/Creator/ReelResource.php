<?php

namespace App\Http\Resources\V6\Customer\Creator;

use App\Services\New\Creator\ReelService;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ReelResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $reels = app(ReelService::class);
        $isPublic = $this->status === 'approved';

        return [
            'id' => $this->id,
            'status' => $this->status,
            'caption' => $this->caption,
            'duration_seconds' => $this->duration_seconds,
            'video_url' => $isPublic ? $reels->publicUrl($this->public_video_path) : null,
            'thumbnail_url' => $isPublic ? $reels->publicUrl($this->public_thumbnail_path) : null,
            'rejection_reason' => $this->status === 'rejected' ? $this->rejection_reason : null,
            'published_at' => $this->published_at,
            'counts' => [
                'views' => $this->view_count,
                'likes' => $this->like_count,
                'shares' => $this->share_count,
                'comments' => $this->comment_count,
                'product_clicks' => $this->click_count,
            ],
            'liked' => $this->resource->getAttribute('liked'),
            'creator' => $this->whenLoaded('creator', fn () => [
                'id' => $this->creator->id,
                'handle' => $this->creator->handle,
                'display_name' => $this->creator->display_name,
            ]),
            'products' => $this->whenLoaded('tags', fn () => $this->tags->filter(fn ($tag) => $tag->product !== null)->map(fn ($tag) => [
                'tag_id' => $tag->id,
                'id' => $tag->product->id,
                'name' => $tag->product->name,
                'slug' => $tag->product->slug,
                'thumbnail_full_url' => $tag->product->thumbnail_full_url,
                'unit_price' => $tag->product->unit_price,
            ])->values()),
        ];
    }
}
