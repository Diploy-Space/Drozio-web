<?php

namespace Modules\Wholesale\app\Http\Requests\Admin\Grn;

use App\Http\Requests\BaseRequest;

class VerifyRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'note' => ['nullable', 'string', 'max:500'],
            'adjustment_reference' => ['nullable', 'string', 'max:80'],
        ];
    }

    public function messages(): array
    {
        return [
            'note.max' => translate('The note is too long'),
            'adjustment_reference.max' => translate('The adjustment reference is too long'),
        ];
    }
}
