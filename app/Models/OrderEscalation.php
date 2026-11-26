<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class OrderEscalation extends Model
{
    public const STATUS_QUEUED = 'queued';

    public const STATUS_SENT = 'sent';

    public const STATUS_FAILED = 'failed';

    public const STATUS_SENDING = 'sending';

    public const STATUS_SKIPPED = 'skipped';

    protected $table = 'drojio_order_escalations';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'attempt' => 'integer',
            'provider_response' => 'array',
            'scheduled_at' => 'datetime',
            'sent_at' => 'datetime',
        ];
    }

    public function step(): BelongsTo
    {
        return $this->belongsTo(EscalationStep::class, 'step_id');
    }

    public function orderMeta(): BelongsTo
    {
        return $this->belongsTo(QuickOrderMeta::class, 'order_id', 'order_id');
    }
}
