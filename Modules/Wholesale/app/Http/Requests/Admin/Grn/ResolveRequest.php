<?php

namespace Modules\Wholesale\app\Http\Requests\Admin\Grn;

use App\Http\Requests\BaseRequest;

class ResolveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'decision' => ['required', 'in:uphold,reject'],
            'note' => ['required', 'string', 'min:3', 'max:500'],
            'adjustment_reference' => ['nullable', 'required_if:decision,uphold', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'decision.required' => translate('Choose how to resolve the dispute'),
            'decision.in' => translate('Choose how to resolve the dispute'),
            'note.required' => translate('A resolution note is required'),
            'adjustment_reference.required_if' => translate('Enter the refund or credit reference for an upheld dispute'),
        ];
    }
}
