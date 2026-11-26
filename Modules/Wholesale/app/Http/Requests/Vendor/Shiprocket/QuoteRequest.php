<?php

namespace Modules\Wholesale\app\Http\Requests\Vendor\Shiprocket;

use App\Http\Requests\BaseRequest;

class QuoteRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'weight_kg' => ['required', 'numeric', 'min:0.01', 'max:5000'],
            'length_cm' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'breadth_cm' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'height_cm' => ['nullable', 'numeric', 'min:1', 'max:500'],
            'note' => ['nullable', 'string', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return [
            'weight_kg.required' => translate('Parcel weight is required'),
            'weight_kg.min' => translate('Parcel weight must be more than zero'),
            'weight_kg.max' => translate('Parcel weight is too large for a courier booking'),
            'length_cm.min' => translate('Parcel size must be at least 1 cm'),
            'breadth_cm.min' => translate('Parcel size must be at least 1 cm'),
            'height_cm.min' => translate('Parcel size must be at least 1 cm'),
            'length_cm.max' => translate('Parcel size is too large for a courier booking'),
            'breadth_cm.max' => translate('Parcel size is too large for a courier booking'),
            'height_cm.max' => translate('Parcel size is too large for a courier booking'),
        ];
    }
}
