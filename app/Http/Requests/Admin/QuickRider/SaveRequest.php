<?php

namespace App\Http\Requests\Admin\QuickRider;

use App\Http\Requests\BaseRequest;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'quick_enabled' => ['nullable', 'boolean'],
            'quick_capacity' => ['required', 'integer', 'min:1', 'max:5'],
        ];
    }

    public function messages(): array
    {
        return [
            'quick_capacity.required' => translate('Capacity is required'),
            'quick_capacity.min' => translate('Capacity must be at least 1'),
            'quick_capacity.max' => translate('Capacity cannot exceed 5'),
        ];
    }
}
