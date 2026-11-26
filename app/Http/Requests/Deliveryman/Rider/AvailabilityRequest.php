<?php

namespace App\Http\Requests\Deliveryman\Rider;

use App\Http\Requests\BaseRequest;

class AvailabilityRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'is_online' => ['required', 'boolean'],
            'latitude' => ['nullable', 'required_with:longitude', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'numeric', 'between:-180,180'],
        ];
    }

    public function messages(): array
    {
        return [
            'is_online.required' => translate('Online status is required'),
            'is_online.boolean' => translate('Online status must be on or off'),
            'latitude.required_with' => translate('Latitude and longitude must be sent together'),
            'longitude.required_with' => translate('Latitude and longitude must be sent together'),
            'latitude.between' => translate('Latitude is invalid'),
            'longitude.between' => translate('Longitude is invalid'),
        ];
    }
}
