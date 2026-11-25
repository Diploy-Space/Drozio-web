<?php

namespace App\Http\Requests\Admin\EscalationProvider;

use App\Http\Requests\BaseRequest;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'status' => ['nullable', 'boolean'],
            'phone_number_id' => ['nullable', 'string', 'max:100'],
            'access_token' => ['nullable', 'string', 'max:1000'],
            'template_name' => ['nullable', 'string', 'max:100', 'regex:/^[a-z0-9_]+$/'],
            'template_language' => ['nullable', 'string', 'max:10'],
            'api_version' => ['nullable', 'string', 'max:10', 'regex:/^v[0-9.]+$/'],
            'account_sid' => ['nullable', 'string', 'max:100'],
            'auth_token' => ['nullable', 'string', 'max:200'],
            'from_number' => ['nullable', 'string', 'max:20', 'regex:/^\+[1-9][0-9]{7,14}$/'],
            'message' => ['nullable', 'string', 'max:300'],
            'language' => ['nullable', 'string', 'max:10'],
        ];
    }

    public function messages(): array
    {
        return [
            'template_name.regex' => translate('Template name may only contain lowercase letters, numbers and underscores'),
            'api_version.regex' => translate('API version is invalid'),
            'from_number.regex' => translate('From number must be in international format, for example +14155550100'),
            'message.max' => translate('Message is too long'),
        ];
    }
}
