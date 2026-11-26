<?php

namespace App\Http\Requests\Admin\Creator;

use App\Http\Requests\BaseRequest;

class SettingsRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'auto_approve_creators' => ['nullable', 'boolean'],
            'auto_approve_reels' => ['nullable', 'boolean'],
            'hold_days' => ['required', 'integer', 'min:0', 'max:365'],
            'attribution_window_days' => ['required', 'integer', 'min:1', 'max:90'],
            'max_affiliate_rate' => ['required', 'numeric', 'min:0', 'max:100'],
            'min_payout_amount' => ['required', 'numeric', 'min:0', 'max:10000000'],
            'max_reel_mb' => ['required', 'integer', 'min:1', 'max:500'],
            'max_reel_seconds' => ['required', 'integer', 'min:5', 'max:600'],
            'max_tags_per_reel' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'hold_days.required' => translate('Commission hold period is required'),
            'hold_days.max' => translate('Hold period cannot exceed 365 days'),
            'attribution_window_days.required' => translate('Attribution window is required'),
            'max_affiliate_rate.required' => translate('Maximum commission rate is required'),
            'min_payout_amount.required' => translate('Minimum payout is required'),
            'max_reel_mb.required' => translate('Maximum video size is required'),
            'max_reel_seconds.required' => translate('Maximum video length is required'),
            'max_tags_per_reel.required' => translate('Maximum tagged products is required'),
        ];
    }
}
