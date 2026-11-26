<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class QuickCart extends Model
{
    protected $table = 'drojio_quick_carts';

    protected $guarded = [];

    public function quickStore(): BelongsTo
    {
        return $this->belongsTo(QuickStore::class, 'quick_store_id');
    }

    public function items(): HasMany
    {
        return $this->hasMany(QuickCartItem::class, 'quick_cart_id')->orderBy('id');
    }
}
