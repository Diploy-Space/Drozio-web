<?php

namespace App\Http\Requests\Admin\FeatureFlag;

use App\Http\Requests\BaseRequest;

class UpdateStatusRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'status' => ['required', 'boolean'],
        ];
    }

    public function messages(): array
    {
        return [
            'status.required' => translate('Status is required'),
            'status.boolean' => translate('Status must be on or off'),
        ];
    }
}
