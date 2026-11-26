<?php

namespace Modules\AI\app\Http\Resources\Vendor;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class AiJobResource extends JsonResource
{
    public function toArray(Request $request): array
    {
        $isImage = $this->kind === 'image';
        $draftReady = in_array($this->status, ['completed', 'approved'], true);

        return [
            'id' => $this->id,
            'kind' => $this->kind,
            'mode' => $this->mode,
            'status' => $this->status,
            'progress' => $this->progress,
            'product_id' => $this->product_id,
            'attempt' => $this->attempt,
            'regenerate_count' => $this->regenerate_count,
            'credits_charged' => $this->credits_held,
            'error' => $this->status === 'failed' ? ['code' => $this->error_code, 'message' => $this->error_message] : null,
            'original_url' => $isImage && $this->original_asset_id ? $this->assetUrl($this->original_asset_id) : null,
            'draft_url' => $isImage && $draftReady && $this->draft_asset_id ? $this->assetUrl($this->draft_asset_id) : null,
            'published' => $isImage && $this->status === 'approved' ? [
                'image_name' => $this->publishedAsset ? basename($this->publishedAsset->path) : null,
            ] : null,
            'draft' => $isImage ? null : ($draftReady ? $this->draft : null),
            'is_draft' => $this->status !== 'approved',
            'created_at' => $this->created_at,
            'completed_at' => $this->completed_at,
            'approved_at' => $this->approved_at,
        ];
    }

    private function assetUrl(int $assetId): string
    {
        return url('/api/v6/drojio/vendor/ai/assets/'.$assetId);
    }
}
