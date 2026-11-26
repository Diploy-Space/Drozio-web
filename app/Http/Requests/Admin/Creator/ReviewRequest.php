<?php

namespace App\Http\Requests\Admin\Creator;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;

class ReviewRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'action' => ['required', Rule::in(['approve', 'reject', 'suspend'])],
            'reason' => ['nullable', 'string', 'max:255', 'required_if:action,reject', 'required_if:action,suspend'],
        ];
    }

    public function messages(): array
    {
        return [
            'action.required' => translate('Action is required'),
            'action.in' => translate('Action is not supported'),
            'reason.required_if' => translate('A reason is required'),
            'reason.max' => translate('Reason is too long'),
        ];
    }
}
