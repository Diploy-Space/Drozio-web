<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class RiderLocation extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'drojio_rider_locations';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'latitude' => 'float',
            'longitude' => 'float',
            'accuracy_m' => 'float',
            'heading' => 'float',
            'speed_kmh' => 'float',
            'recorded_at' => 'datetime',
        ];
    }
}
