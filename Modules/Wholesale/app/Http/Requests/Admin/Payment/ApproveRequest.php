<?php

namespace Modules\Wholesale\app\Http\Requests\Admin\Payment;

use App\Http\Requests\BaseRequest;

class ApproveRequest extends BaseRequest
{
    public function rules(): array
    {
        return ['approved_amount' => ['required', 'numeric', 'gt:0']];
    }

    public function messages(): array
    {
        return [
            'approved_amount.required' => translate('Approved amount is required'),
            'approved_amount.gt' => translate('Amount must be more than zero'),
        ];
    }
}
