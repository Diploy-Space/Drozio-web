<?php

namespace App\Http\Requests\Customer\Quick;

use App\Http\Requests\BaseRequest;

class UpdateItemRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'quantity.required' => translate('Quantity is required'),
            'quantity.min' => translate('Quantity must be at least 1'),
            'quantity.max' => translate('Quantity is too large'),
        ];
    }
}
