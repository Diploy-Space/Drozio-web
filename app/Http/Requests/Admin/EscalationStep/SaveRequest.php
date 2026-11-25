<?php

namespace App\Http\Requests\Admin\EscalationStep;

use App\Http\Requests\BaseRequest;
use App\Models\EscalationStep;
use Illuminate\Validation\Rule;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'channel' => ['required', Rule::in(EscalationStep::CHANNELS)],
            'delay_seconds' => ['required', 'integer', 'min:10', 'max:86400'],
            'max_attempts' => ['required', 'integer', 'min:1', 'max:10'],
            'retry_interval_seconds' => ['required', 'integer', 'min:0', 'max:3600'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'channel.required' => translate('Channel is required'),
            'channel.in' => translate('Channel is not supported'),
            'delay_seconds.required' => translate('Delay is required'),
            'delay_seconds.min' => translate('Delay must be at least 10 seconds'),
            'delay_seconds.max' => translate('Delay cannot exceed 24 hours'),
            'max_attempts.required' => translate('Maximum attempts is required'),
            'max_attempts.min' => translate('Maximum attempts must be at least 1'),
            'max_attempts.max' => translate('Maximum attempts cannot exceed 10'),
            'retry_interval_seconds.required' => translate('Retry interval is required'),
        ];
    }
}
