<?php

namespace App\Http\Requests\Admin\Creator;

use App\Http\Requests\BaseRequest;

class ReasonRequest extends BaseRequest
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
            'reason.required' => translate('A reason is required'),
            'reason.min' => translate('Reason is too short'),
            'reason.max' => translate('Reason is too long'),
        ];
    }
}
