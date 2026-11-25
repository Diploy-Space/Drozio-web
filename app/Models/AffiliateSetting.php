<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class AffiliateSetting extends Model
{
    protected $table = 'drojio_affiliate_settings';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['is_enabled' => 'boolean', 'rate_percent' => 'float'];
    }
}
