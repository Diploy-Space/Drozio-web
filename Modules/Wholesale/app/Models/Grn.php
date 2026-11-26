<?php

namespace Modules\Wholesale\app\Models;

use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Grn extends Model
{
    public const STATUS_DRAFT = 'draft';

    public const STATUS_SUBMITTED = 'submitted';

    public const STATUS_VERIFIED = 'verified';

    public const STATUS_DISPUTED = 'disputed';

    protected $table = 'drojio_wholesale_grns';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['received_at' => 'datetime', 'submitted_at' => 'datetime', 'verified_at' => 'datetime'];
    }

    public function items(): HasMany
    {
        return $this->hasMany(GrnItem::class, 'grn_id');
    }

    public function attachments(): HasMany
    {
        return $this->hasMany(GrnAttachment::class, 'grn_id');
    }

    public function disputes(): HasMany
    {
        return $this->hasMany(GrnDispute::class, 'grn_id')->latest('id');
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
