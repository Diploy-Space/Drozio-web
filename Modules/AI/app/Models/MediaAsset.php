<?php

namespace Modules\AI\app\Models;

use Illuminate\Database\Eloquent\Model;

class MediaAsset extends Model
{
    public const UPDATED_AT = null;

    public const KIND_ORIGINAL = 'original';

    public const KIND_GENERATED = 'generated';

    public const KIND_PUBLISHED = 'published';

    protected $table = 'drojio_media_assets';

    protected $guarded = [];

    protected function casts(): array
    {
        return ['size_bytes' => 'integer'];
    }
}
