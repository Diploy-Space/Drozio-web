<?php

namespace Modules\Wholesale\app\Models;

use Illuminate\Database\Eloquent\Model;

class GrnAttachment extends Model
{
    protected $table = 'drojio_wholesale_grn_attachments';

    protected $guarded = [];

    protected $hidden = ['path'];
}
