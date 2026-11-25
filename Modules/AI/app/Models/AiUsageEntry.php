<?php

namespace Modules\AI\app\Models;

use Illuminate\Database\Eloquent\Model;

class AiUsageEntry extends Model
{
    public const UPDATED_AT = null;

    public const ENTRY_DEBIT = 'debit';

    public const ENTRY_REFUND = 'refund';

    public const ENTRY_GRANT = 'grant';

    protected $table = 'drojio_ai_usage_ledger';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'credits' => 'integer',
            'cost_amount' => 'decimal:4',
        ];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new \LogicException('The AI usage ledger is append-only.'));
        static::deleting(static fn () => throw new \LogicException('The AI usage ledger is append-only.'));
    }
}
