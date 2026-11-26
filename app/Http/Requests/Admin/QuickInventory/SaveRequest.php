<?php

namespace App\Http\Requests\Admin\QuickInventory;

use App\Http\Requests\BaseRequest;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'product_id' => ['required', 'integer', 'exists:products,id'],
            'stock_quantity' => ['required', 'integer', 'min:0', 'max:1000000'],
            'is_active' => ['nullable', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'product_id.required' => translate('Product is required'),
            'product_id.exists' => translate('Product not found'),
            'stock_quantity.required' => translate('Stock quantity is required'),
            'stock_quantity.min' => translate('Stock quantity cannot be negative'),
        ];
    }
}
