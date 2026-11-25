<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuickOrderMeta extends Model
{
    public const STATUS_PLACED = 'placed';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_READY = 'ready';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_REJECTED = 'rejected';

    public const OPEN_STATUSES = [self::STATUS_PLACED, self::STATUS_ACCEPTED, self::STATUS_READY, self::STATUS_DISPATCHED];

    protected $table = 'drojio_quick_order_meta';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'distance_km' => 'float',
            'delivery_fee' => 'decimal:2',
            'estimated_minutes' => 'integer',
            'target_minutes' => 'integer',
            'refund_required' => 'boolean',
            'estimated_delivery_at' => 'datetime',
            'accept_deadline_at' => 'datetime',
            'accepted_at' => 'datetime',
            'ready_at' => 'datetime',
            'delivered_at' => 'datetime',
            'cancelled_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function quickStore(): BelongsTo
    {
        return $this->belongsTo(QuickStore::class, 'quick_store_id');
    }

    public function assignments(): HasMany
    {
        return $this->hasMany(RiderAssignment::class, 'order_id', 'order_id')->orderBy('id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(QuickOrderEvent::class, 'order_id', 'order_id')->orderBy('id');
    }
}
