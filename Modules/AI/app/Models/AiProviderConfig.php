<?php

namespace Modules\AI\app\Models;

use Illuminate\Database\Eloquent\Model;

class AiProviderConfig extends Model
{
    public const CAPABILITY_IMAGE_ENHANCEMENT = 'image_enhancement';

    protected $table = 'drojio_ai_provider_configs';

    protected $guarded = [];

    protected $hidden = ['api_key'];

    protected function casts(): array
    {
        return [
            'api_key' => 'encrypted',
            'is_active' => 'boolean',
            'settings' => 'array',
            'cost_per_job' => 'decimal:4',
        ];
    }
}
