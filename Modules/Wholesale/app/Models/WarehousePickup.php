<?php

namespace Modules\Wholesale\app\Models;

use Illuminate\Database\Eloquent\Model;

class WarehousePickup extends Model
{
    public const STATUS_READY = 'ready';

    public const STATUS_RELEASED = 'released';

    public const STATUS_EXPIRED = 'expired';

    public const MAX_FAILED_ATTEMPTS = 5;

    protected $table = 'drojio_wholesale_warehouse_pickups';

    protected $guarded = [];

    protected $hidden = ['pickup_code'];

    protected function casts(): array
    {
        return [
            'pickup_code' => 'encrypted',
            'ready_at' => 'datetime',
            'expires_at' => 'datetime',
            'released_at' => 'datetime',
        ];
    }
}
