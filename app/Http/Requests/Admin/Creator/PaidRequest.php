<?php

namespace App\Http\Requests\Admin\Creator;

use App\Http\Requests\BaseRequest;

class PaidRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'reference' => ['required', 'string', 'min:3', 'max:120'],
        ];
    }

    public function messages(): array
    {
        return [
            'reference.required' => translate('A payment reference is required'),
            'reference.min' => translate('Payment reference is too short'),
        ];
    }
}
