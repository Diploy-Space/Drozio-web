<?php

namespace App\Http\Requests\Customer\Creator;

use App\Http\Requests\BaseRequest;

class UpdateProfileRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'display_name' => ['sometimes', 'string', 'min:2', 'max:80'],
            'bio' => ['sometimes', 'nullable', 'string', 'max:300'],
        ];
    }

    public function messages(): array
    {
        return [
            'display_name.min' => translate('Display name is too short'),
            'display_name.max' => translate('Display name is too long'),
            'bio.max' => translate('Bio is too long'),
        ];
    }
}
