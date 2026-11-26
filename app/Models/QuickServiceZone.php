<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuickServiceZone extends Model
{
    protected $table = 'drojio_service_zones';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'is_active' => 'boolean',
            'radius_km' => 'float',
            'pincodes' => 'array',
            'delivery_target_minutes' => 'integer',
            'minutes_per_km' => 'integer',
            'rider_buffer_minutes' => 'integer',
            'base_fee' => 'decimal:2',
            'per_km_fee' => 'decimal:2',
            'free_delivery_over' => 'decimal:2',
            'min_order_amount' => 'decimal:2',
        ];
    }

    public function stores(): HasMany
    {
        return $this->hasMany(QuickStore::class, 'service_zone_id');
    }
}
