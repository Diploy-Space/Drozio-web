<?php

namespace App\Http\Requests\Customer\Quick;

use App\Http\Requests\BaseRequest;

class LocationRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'latitude' => ['nullable', 'required_with:longitude', 'required_without:pincode', 'numeric', 'between:-90,90'],
            'longitude' => ['nullable', 'required_with:latitude', 'required_without:pincode', 'numeric', 'between:-180,180'],
            'pincode' => ['nullable', 'required_without:latitude', 'string', 'max:20', 'regex:/^[A-Za-z0-9 -]+$/'],
            'limit' => ['nullable', 'integer', 'min:1', 'max:50'],
            'offset' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'latitude.required_without' => translate('Provide a location or a PIN code'),
            'latitude.required_with' => translate('Latitude and longitude must be sent together'),
            'longitude.required_without' => translate('Provide a location or a PIN code'),
            'longitude.required_with' => translate('Latitude and longitude must be sent together'),
            'latitude.between' => translate('Latitude is invalid'),
            'longitude.between' => translate('Longitude is invalid'),
            'pincode.required_without' => translate('Provide a location or a PIN code'),
            'pincode.regex' => translate('PIN code is invalid'),
        ];
    }
}
