<?php

namespace Modules\Wholesale\app\Models;

use Illuminate\Database\Eloquent\Model;

class GrnDispute extends Model
{
    public const STATUS_OPEN = 'open';

    public const STATUS_RESOLVED = 'resolved';

    public const STATUS_REJECTED = 'rejected';

    protected $table = 'drojio_wholesale_grn_disputes';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['resolved_at' => 'datetime'];
    }
}
