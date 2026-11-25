<?php

namespace App\Http\Requests\Customer\Creator;

use App\Http\Requests\BaseRequest;

class TagRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.required' => translate('Product is required'),
        ];
    }
}
