<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuickStore extends Model
{
    protected $table = 'drojio_quick_stores';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'radius_km' => 'float',
            'is_enabled' => 'boolean',
            'is_accepting_orders' => 'boolean',
            'prep_time_minutes' => 'integer',
        ];
    }

    public function shop(): BelongsTo
    {
        return $this->belongsTo(Shop::class);
    }

    public function serviceZone(): BelongsTo
    {
        return $this->belongsTo(QuickServiceZone::class, 'service_zone_id');
    }

    public function inventory(): HasMany
    {
        return $this->hasMany(QuickInventory::class, 'quick_store_id');
    }
}
