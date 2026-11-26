<?php

namespace App\Http\Requests\Vendor\Quick;

use App\Http\Requests\BaseRequest;

class RejectRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'reason' => ['required', 'string', 'min:3', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'reason.required' => translate('A reason is required to reject an order'),
            'reason.min' => translate('Reason is too short'),
            'reason.max' => translate('Reason is too long'),
        ];
    }
}
