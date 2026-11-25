<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class CreatorAttribution extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'drojio_creator_attributions';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['rate_percent' => 'float', 'clicked_at' => 'datetime', 'expires_at' => 'datetime'];
    }
}
