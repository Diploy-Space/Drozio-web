<?php

namespace App\Http\Requests\Customer\Creator;

use App\Http\Requests\BaseRequest;

class ApplyRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'handle' => ['required', 'string', 'min:3', 'max:30', 'regex:/^[a-z0-9_]+$/'],
            'display_name' => ['required', 'string', 'min:2', 'max:80'],
            'bio' => ['nullable', 'string', 'max:300'],
        ];
    }

    protected function prepareForValidation(): void
    {
        if (is_string($this->input('handle'))) {
            $this->merge(['handle' => strtolower(trim($this->input('handle')))]);
        }
    }

    public function messages(): array
    {
        return [
            'handle.required' => translate('Handle is required'),
            'handle.min' => translate('Handle must be at least 3 characters'),
            'handle.max' => translate('Handle cannot exceed 30 characters'),
            'handle.regex' => translate('Handle may only contain lowercase letters, numbers and underscores'),
            'display_name.required' => translate('Display name is required'),
            'bio.max' => translate('Bio is too long'),
        ];
    }
}
