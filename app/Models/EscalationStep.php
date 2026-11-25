<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Model;

class EscalationStep extends Model
{
    public const CHANNEL_WHATSAPP = 'whatsapp';

    public const CHANNEL_EMAIL = 'email';

    public const CHANNEL_VOICE = 'voice';

    public const CHANNEL_AUTO_CANCEL = 'auto_cancel';

    public const CHANNELS = [self::CHANNEL_WHATSAPP, self::CHANNEL_EMAIL, self::CHANNEL_VOICE, self::CHANNEL_AUTO_CANCEL];

    protected $table = 'drojio_escalation_steps';

    protected $guarded = [];

    protected function casts(): array
    {
        return [
            'delay_seconds' => 'integer',
            'max_attempts' => 'integer',
            'retry_interval_seconds' => 'integer',
            'is_active' => 'boolean',
        ];
    }
}
