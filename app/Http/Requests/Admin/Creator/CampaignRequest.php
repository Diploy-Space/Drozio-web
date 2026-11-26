<?php

namespace App\Http\Requests\Admin\Creator;

use App\Http\Requests\BaseRequest;

class CampaignRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'description' => ['nullable', 'string', 'max:500'],
            'bonus_rate_percent' => ['required', 'numeric', 'min:0', 'max:50'],
            'starts_at' => ['required', 'date'],
            'ends_at' => ['required', 'date', 'after:starts_at'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('Campaign name is required'),
            'bonus_rate_percent.required' => translate('Bonus rate is required'),
            'bonus_rate_percent.max' => translate('Bonus rate cannot exceed 50 percent'),
            'starts_at.required' => translate('Start date is required'),
            'ends_at.required' => translate('End date is required'),
            'ends_at.after' => translate('End date must be after the start date'),
        ];
    }
}
