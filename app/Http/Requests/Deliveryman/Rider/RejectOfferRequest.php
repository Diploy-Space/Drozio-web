<?php

namespace App\Http\Requests\Deliveryman\Rider;

use App\Http\Requests\BaseRequest;

class RejectOfferRequest extends BaseRequest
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
