<?php

namespace App\Http\Requests\Vendor\Quick;

use App\Http\Requests\BaseRequest;

class SettingsRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'is_accepting_orders' => ['sometimes', 'boolean'],
            'opens_at' => ['sometimes', 'nullable', 'date_format:H:i'],
            'closes_at' => ['sometimes', 'nullable', 'date_format:H:i'],
            'prep_time_minutes' => ['sometimes', 'integer', 'min:1', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'is_accepting_orders.boolean' => translate('Accepting orders must be on or off'),
            'opens_at.date_format' => translate('Opening time is invalid'),
            'closes_at.date_format' => translate('Closing time is invalid'),
            'prep_time_minutes.min' => translate('Preparation time must be at least 1 minute'),
            'prep_time_minutes.max' => translate('Preparation time cannot exceed 120 minutes'),
        ];
    }
}
