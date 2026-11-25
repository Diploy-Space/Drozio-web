<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class ReelEvent extends Model
{
    public const UPDATED_AT = null;

    public const TYPE_VIEW = 'view';

    public const TYPE_LIKE = 'like';

    public const TYPE_UNLIKE = 'unlike';

    public const TYPE_SHARE = 'share';

    public const TYPE_COMMENT = 'comment';

    public const TYPE_PRODUCT_CLICK = 'product_click';

    public const TYPES = [self::TYPE_VIEW, self::TYPE_LIKE, self::TYPE_UNLIKE, self::TYPE_SHARE, self::TYPE_COMMENT, self::TYPE_PRODUCT_CLICK];

    protected $table = 'drojio_reel_events';

    protected $guarded = [];
}
