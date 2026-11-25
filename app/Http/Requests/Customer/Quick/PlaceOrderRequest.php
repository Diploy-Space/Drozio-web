<?php

namespace App\Http\Requests\Customer\Quick;

use App\Http\Requests\BaseRequest;

class PlaceOrderRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'address_id' => ['required', 'integer', 'min:1'],
            'payment_method' => ['required', 'in:cash_on_delivery'],
            'order_note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'address_id.required' => translate('Delivery address is required'),
            'payment_method.required' => translate('Payment method is required'),
            'payment_method.in' => translate('Only cash on delivery is available for quick delivery'),
            'order_note.max' => translate('Order note is too long'),
        ];
    }
}
