<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class CreatorCommission extends Model
{
    public const STATUS_ACCRUED = 'accrued';

    public const STATUS_REVERSED = 'reversed';

    public const STATUS_VOID = 'void';

    protected $table = 'drojio_creator_commissions';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'base_amount' => 'decimal:2',
            'rate_percent' => 'float',
            'amount' => 'decimal:2',
            'delivered_at' => 'datetime',
            'available_at' => 'datetime',
            'reversed_at' => 'datetime',
        ];
    }

    public function creator(): BelongsTo
    {
        return $this->belongsTo(CreatorProfile::class, 'creator_id');
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
