<?php

namespace App\Http\Requests\Deliveryman\Rider;

use App\Http\Requests\BaseRequest;

class LocationRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
            'accuracy' => ['nullable', 'numeric', 'min:0', 'max:100000'],
            'heading' => ['nullable', 'numeric', 'between:0,360'],
            'speed' => ['nullable', 'numeric', 'min:0', 'max:400'],
            'recorded_at' => ['nullable', 'date'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => translate('Latitude is required'),
            'latitude.between' => translate('Latitude is invalid'),
            'longitude.required' => translate('Longitude is required'),
            'longitude.between' => translate('Longitude is invalid'),
            'heading.between' => translate('Heading is invalid'),
            'speed.max' => translate('Speed is invalid'),
            'recorded_at.date' => translate('Recorded time is invalid'),
        ];
    }
}
