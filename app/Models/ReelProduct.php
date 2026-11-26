<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class ReelProduct extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'drojio_reel_products';

    protected $guarded = [];

    public function reel(): BelongsTo
    {
        return $this->belongsTo(Reel::class);
    }

    public function product(): BelongsTo
    {
        return $this->belongsTo(Product::class);
    }
}
