<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class CreatorLedgerEntry extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_ACCRUAL = 'commission_accrual';

    public const TYPE_REVERSAL = 'commission_reversal';

    public const TYPE_PAYOUT_REQUEST = 'payout_request';

    public const TYPE_PAYOUT_REVERSAL = 'payout_reversal';

    public const TYPE_ADJUSTMENT = 'adjustment';

    protected $table = 'drojio_creator_ledger';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'available_at' => 'datetime'];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('The creator ledger is append-only.'));
        static::deleting(static fn () => throw new LogicException('The creator ledger is append-only.'));
    }
}
