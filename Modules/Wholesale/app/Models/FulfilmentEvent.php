<?php

namespace Modules\Wholesale\app\Models;

use Illuminate\Database\Eloquent\Model;
use LogicException;

class FulfilmentEvent extends Model
{
    public const UPDATED_AT = null;

    protected $table = 'drojio_wholesale_fulfilment_events';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['meta' => 'array'];
    }

    protected static function booted(): void
    {
        static::updating(static fn () => throw new LogicException('Fulfilment events are append-only.'));
        static::deleting(static fn () => throw new LogicException('Fulfilment events are append-only.'));
    }
}
