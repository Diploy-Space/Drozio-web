<?php

namespace App\Http\Requests\Admin\QuickStore;

use App\Http\Requests\BaseRequest;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'shop_id' => ['required', 'integer', 'exists:shops,id'],
            'service_zone_id' => ['nullable', 'integer', 'exists:drojio_service_zones,id'],
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'pincode' => ['nullable', 'string', 'max:20', 'regex:/^[A-Za-z0-9 -]+$/'],
            'is_enabled' => ['nullable', 'boolean'],
            'is_accepting_orders' => ['nullable', 'boolean'],
            'opens_at' => ['nullable', 'date_format:H:i'],
            'closes_at' => ['nullable', 'date_format:H:i'],
            'prep_time_minutes' => ['required', 'integer', 'min:1', 'max:120'],
            'radius_km' => ['nullable', 'numeric', 'min:0.5', 'max:50'],
        ];
    }

    public function messages(): array
    {
        return [
            'shop_id.required' => translate('Shop is required'),
            'shop_id.exists' => translate('Shop not found'),
            'service_zone_id.exists' => translate('Service zone not found'),
            'latitude.required' => translate('Latitude is required'),
            'latitude.between' => translate('Latitude is invalid'),
            'longitude.required' => translate('Longitude is required'),
            'longitude.between' => translate('Longitude is invalid'),
            'pincode.regex' => translate('PIN code is invalid'),
            'opens_at.date_format' => translate('Opening time is invalid'),
            'closes_at.date_format' => translate('Closing time is invalid'),
            'prep_time_minutes.required' => translate('Preparation time is required'),
            'radius_km.min' => translate('Service radius must be at least 0.5 km'),
            'radius_km.max' => translate('Service radius cannot exceed 50 km'),
        ];
    }
}
