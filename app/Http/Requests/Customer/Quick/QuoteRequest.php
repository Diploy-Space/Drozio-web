<?php

namespace App\Http\Requests\Customer\Quick;

use App\Http\Requests\BaseRequest;

class QuoteRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'latitude' => ['required', 'numeric', 'between:-90,90'],
            'longitude' => ['required', 'numeric', 'between:-180,180'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required' => translate('Delivery location is required'),
            'latitude.between' => translate('Latitude is invalid'),
            'longitude.required' => translate('Delivery location is required'),
            'longitude.between' => translate('Longitude is invalid'),
        ];
    }
}
