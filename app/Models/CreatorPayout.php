<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreatorPayout extends Model
{
    public const STATUS_REQUESTED = 'requested';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_PAID = 'paid';

    public const STATUS_REJECTED = 'rejected';

    public const METHOD_WALLET = 'wallet';

    public const METHOD_BANK = 'bank_transfer';

    protected $table = 'drojio_creator_payouts';

    protected $guarded = [];

    protected $hidden = ['details'];

    protected function casts(): array
    {
        return [
            'amount' => 'decimal:2',
            'details' => 'encrypted:array',
            'reviewed_at' => 'datetime',
            'paid_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_id');
    }
}
