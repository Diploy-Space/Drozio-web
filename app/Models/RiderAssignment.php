<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class RiderAssignment extends Model
{
    public const STATUS_OFFERED = 'offered';

    public const STATUS_ACCEPTED = 'accepted';

    public const STATUS_PICKED_UP = 'picked_up';

    public const STATUS_COMPLETED = 'completed';

    public const STATUS_REJECTED = 'rejected';

    public const STATUS_EXPIRED = 'expired';

    public const STATUS_CANCELLED = 'cancelled';

    public const STATUS_FAILED = 'failed';

    public const ACTIVE_STATUSES = [self::STATUS_ACCEPTED, self::STATUS_PICKED_UP];

    protected $table = 'drojio_rider_assignments';

    protected $guarded = [];

    protected $hidden = ['pickup_code'];

    protected function casts(): array
    {
        return [
            'distance_to_store_km' => 'float',
            'offered_at' => 'datetime',
            'expires_at' => 'datetime',
            'responded_at' => 'datetime',
            'arrived_pickup_at' => 'datetime',
            'picked_up_at' => 'datetime',
            'otp_verified_at' => 'datetime',
            'delivered_at' => 'datetime',
            'failed_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class);
    }

    public function rider(): BelongsTo
    {
        return $this->belongsTo(DeliveryMan::class, 'rider_id');
    }

    public function orderMeta(): BelongsTo
    {
        return $this->belongsTo(QuickOrderMeta::class, 'order_id', 'order_id');
    }

    public function isActive(): bool
    {
        return in_array($this->status, self::ACTIVE_STATUSES, true);
    }

    public function isLiveOffer(): bool
    {
        return $this->status === self::STATUS_OFFERED && $this->expires_at->isFuture();
    }
}
