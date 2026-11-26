<?php

namespace App\Http\Requests\Customer\Quick;

use App\Http\Requests\BaseRequest;

class CancelOrderRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.max' => translate('Reason is too long'),
        ];
    }
}
