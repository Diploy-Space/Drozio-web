<?php

namespace Modules\Wholesale\app\Http\Requests\Vendor\Fulfilment;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use Modules\Wholesale\app\Models\Fulfilment;

class SelectRequest extends BaseRequest
{
    public function rules(): array
    {
        return ['method' => ['required', 'string', Rule::in(Fulfilment::METHODS)]];
    }

    public function messages(): array
    {
        return [
            'method.required' => translate('Fulfilment method is required'),
            'method.in' => translate('Choose local transport, Shiprocket or warehouse pickup'),
        ];
    }
}
