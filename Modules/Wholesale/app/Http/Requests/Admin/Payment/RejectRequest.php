<?php

namespace Modules\Wholesale\app\Http\Requests\Admin\Payment;

use App\Http\Requests\BaseRequest;

class RejectRequest extends BaseRequest
{
    public function rules(): array
    {
        return ['reason' => ['required', 'string', 'min:3', 'max:500']];
    }

    public function messages(): array
    {
        return ['reason.required' => translate('A rejection reason is required')];
    }
}
