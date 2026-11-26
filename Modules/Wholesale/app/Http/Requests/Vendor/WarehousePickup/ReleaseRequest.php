<?php

namespace Modules\Wholesale\app\Http\Requests\Vendor\WarehousePickup;

use App\Http\Requests\BaseRequest;

class ReleaseRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'code' => ['required', 'digits:6'],
            'receiver_name' => ['required', 'string', 'max:120'],
            'receiver_phone' => ['required', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
        ];
    }

    public function messages(): array
    {
        return [
            'code.required' => translate('Pickup code is required'),
            'code.digits' => translate('Pickup code is 6 digits'),
            'receiver_name.required' => translate('Receiver name is required'),
            'receiver_phone.required' => translate('Receiver phone is required'),
            'receiver_phone.regex' => translate('Receiver phone must be 7 to 15 digits'),
        ];
    }
}
