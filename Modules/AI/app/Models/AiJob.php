<?php

namespace Modules\AI\app\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class AiJob extends Model
{
    public const KIND_IMAGE = 'image';

    public const KIND_CATALOGUE = 'catalogue';

    public const STATUS_QUEUED = 'queued';

    public const STATUS_PROCESSING = 'processing';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_FAILED = 'failed';

    public const STATUS_APPROVED = 'approved';

    protected $table = 'drojio_ai_jobs';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'input' => 'array',
            'draft' => 'array',
            'progress' => 'integer',
            'attempt' => 'integer',
            'regenerate_count' => 'integer',
            'credits_held' => 'integer',
            'cost_amount' => 'decimal:4',
            'started_at' => 'datetime',
            'completed_at' => 'datetime',
            'approved_at' => 'datetime',
        ];
    }

    public function originalAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'original_asset_id');
    }

    public function draftAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'draft_asset_id');
    }

    public function publishedAsset(): BelongsTo
    {
        return $this->belongsTo(MediaAsset::class, 'published_asset_id');
    }

    public function canBeRegenerated(): bool
    {
        return in_array($this->status, [self::STATUS_COMPLETED, self::STATUS_FAILED], true);
    }

    public function isFinal(): bool
    {
        return $this->status === self::STATUS_APPROVED;
    }
}
