<?php

namespace App\Http\Requests\Vendor\Affiliate;

use App\Http\Requests\BaseRequest;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'is_enabled' => ['required', 'boolean'],
            'rate_percent' => ['required', 'numeric', 'min:0', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'is_enabled.required' => translate('Enabled flag is required'),
            'rate_percent.required' => translate('Commission rate is required'),
            'rate_percent.min' => translate('Commission rate cannot be negative'),
            'rate_percent.max' => translate('Commission rate is too high'),
        ];
    }
}
