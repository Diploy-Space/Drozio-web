<?php

namespace Modules\Wholesale\app\Http\Requests\Vendor\WarehousePickup;

use App\Http\Requests\BaseRequest;

class ScheduleRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'warehouse_name' => ['nullable', 'string', 'max:150'],
            'warehouse_address' => ['nullable', 'string', 'max:500'],
            'contact_phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'hold_days' => ['nullable', 'integer', 'min:1', 'max:60'],
        ];
    }

    public function messages(): array
    {
        return [
            'contact_phone.regex' => translate('Contact phone must be 7 to 15 digits'),
            'hold_days.min' => translate('Hold the goods for at least one day'),
            'hold_days.max' => translate('Goods cannot be held for more than 60 days'),
        ];
    }
}
