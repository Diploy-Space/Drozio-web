<?php

namespace Modules\Wholesale\app\Models;

use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

class Fulfilment extends Model
{
    public const METHOD_LOCAL_TRANSPORT = 'local_transport';

    public const METHOD_SHIPROCKET = 'shiprocket';

    public const METHOD_WAREHOUSE_PICKUP = 'warehouse_pickup';

    public const METHODS = [self::METHOD_LOCAL_TRANSPORT, self::METHOD_SHIPROCKET, self::METHOD_WAREHOUSE_PICKUP];

    public const STATUS_PENDING = 'pending';

    public const STATUS_READY = 'ready_for_pickup';

    public const STATUS_DISPATCHED = 'dispatched';

    public const STATUS_IN_TRANSIT = 'in_transit';

    public const STATUS_DELIVERED = 'delivered';

    public const STATUS_PICKED_UP = 'picked_up';

    public const STATUS_CANCELLED = 'cancelled';

    protected $table = 'drojio_wholesale_fulfilments';

    protected $guarded = [];

    protected $hidden = ['dispatch_document_path'];

    protected function casts(): array
    {
        return [
            'transport_charges' => 'decimal:2',
            'dispatch_date' => 'date',
            'expected_delivery_date' => 'date',
            'quote_snapshot' => 'array',
            'dispatched_at' => 'datetime',
            'delivered_at' => 'datetime',
        ];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }

    public function pickup(): HasOne
    {
        return $this->hasOne(WarehousePickup::class, 'fulfilment_id');
    }

    public function events(): HasMany
    {
        return $this->hasMany(FulfilmentEvent::class, 'fulfilment_id')->orderBy('id');
    }
}
