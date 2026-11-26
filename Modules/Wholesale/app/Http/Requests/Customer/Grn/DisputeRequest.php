<?php

namespace Modules\Wholesale\app\Http\Requests\Customer\Grn;

use App\Http\Requests\BaseRequest;

class DisputeRequest extends BaseRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:10', 'max:1000']];
    }

    public function messages(): array
    {
        return [
            'reason.required' => translate('Describe the problem with these goods'),
            'reason.min' => translate('Describe the problem in a little more detail'),
        ];
    }
}
