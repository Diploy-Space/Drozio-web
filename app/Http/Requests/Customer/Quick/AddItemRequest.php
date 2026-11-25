<?php

namespace App\Http\Requests\Customer\Quick;

use App\Http\Requests\BaseRequest;

class AddItemRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'store_id' => ['required', 'integer', 'exists:drojio_quick_stores,id'],
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'quantity' => ['required', 'integer', 'min:1', 'max:100'],
        ];
    }

    public function messages(): array
    {
        return [
            'store_id.required' => translate('Store is required'),
            'store_id.exists' => translate('Store not found'),
            'product_id.required' => translate('Product is required'),
            'product_id.exists' => translate('Product not found'),
            'quantity.required' => translate('Quantity is required'),
            'quantity.min' => translate('Quantity must be at least 1'),
            'quantity.max' => translate('Quantity is too large'),
        ];
    }
}
