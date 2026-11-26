<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class QuickOrderEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'drojio_quick_order_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new \LogicException('Order events are append-only.'));
        static::deleting(static fn () => throw new \LogicException('Order events are append-only.'));
    }
}
