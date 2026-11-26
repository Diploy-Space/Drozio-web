<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreatorCampaign extends Model
{
    protected $table = 'drojio_creator_campaigns';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['bonus_rate_percent' => 'float', 'is_active' => 'boolean', 'starts_at' => 'datetime', 'ends_at' => 'datetime'];
    }
}
