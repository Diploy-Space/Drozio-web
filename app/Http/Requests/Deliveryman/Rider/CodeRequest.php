<?php

namespace App\Http\Requests\Deliveryman\Rider;

use App\Http\Requests\BaseRequest;

class CodeRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'digits:6'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => translate('Code is required'),
            'code.digits' => translate('Code must be 6 digits'),
        ];
    }
}
