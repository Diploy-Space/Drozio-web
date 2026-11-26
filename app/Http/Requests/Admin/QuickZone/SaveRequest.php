<?php

namespace App\Http\Requests\Admin\QuickZone;

use App\Http\Requests\BaseRequest;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:120'],
            'is_active' => ['nullable', 'boolean'],
            'radius_km' => ['required', 'numeric', 'min:0.5', 'max:50'],
            'pincodes' => ['nullable', 'string', 'max:2000'],
            'opens_at' => ['required', 'date_format:H:i'],
            'closes_at' => ['required', 'date_format:H:i'],
            'timezone' => ['required', 'timezone'],
            'delivery_target_minutes' => ['required', 'integer', 'min:5', 'max:240'],
            'minutes_per_km' => ['required', 'integer', 'min:1', 'max:60'],
            'rider_buffer_minutes' => ['required', 'integer', 'min:0', 'max:60'],
            'base_fee' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'per_km_fee' => ['required', 'numeric', 'min:0', 'max:99999999'],
            'free_delivery_over' => ['nullable', 'numeric', 'min:0', 'max:9999999999'],
            'min_order_amount' => ['required', 'numeric', 'min:0', 'max:9999999999'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('Zone name is required'),
            'radius_km.required' => translate('Service radius is required'),
            'radius_km.min' => translate('Service radius must be at least 0.5 km'),
            'radius_km.max' => translate('Service radius cannot exceed 50 km'),
            'opens_at.required' => translate('Opening time is required'),
            'opens_at.date_format' => translate('Opening time is invalid'),
            'closes_at.required' => translate('Closing time is required'),
            'closes_at.date_format' => translate('Closing time is invalid'),
            'timezone.timezone' => translate('Timezone is invalid'),
            'delivery_target_minutes.required' => translate('Delivery target is required'),
            'minutes_per_km.required' => translate('Minutes per km is required'),
            'rider_buffer_minutes.required' => translate('Rider buffer is required'),
            'base_fee.required' => translate('Base fee is required'),
            'per_km_fee.required' => translate('Per km fee is required'),
            'min_order_amount.required' => translate('Minimum order amount is required'),
        ];
    }
}
