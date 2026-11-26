<?php

namespace Modules\AI\app\Http\Requests\Admin\AiJob;

use App\Http\Requests\BaseRequest;

class GrantRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'seller_id' => ['required', 'integer', 'exists:sellers,id'],
            'credits' => ['required', 'integer', 'min:1', 'max:100000'],
            'note' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'seller_id.required' => translate('Vendor is required'),
            'seller_id.exists' => translate('Vendor not found'),
            'credits.required' => translate('Credits are required'),
            'credits.min' => translate('Credits must be at least 1'),
        ];
    }
}
