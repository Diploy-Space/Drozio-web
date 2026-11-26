<?php

namespace Modules\Wholesale\app\Models;

use App\Models\Order;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PaymentEvidence extends Model
{
    public const STATUS_PENDING = 'pending';

    public const STATUS_APPROVED = 'approved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'drojio_wholesale_payment_evidences';

    protected $guarded = [];

    protected $hidden = ['receipt_path'];

    protected function casts(): array
    {
        return ['amount' => 'decimal:2', 'approved_amount' => 'decimal:2', 'payment_date' => 'date', 'reviewed_at' => 'datetime'];
    }

    public function order(): BelongsTo
    {
        return $this->belongsTo(Order::class, 'order_id');
    }
}
