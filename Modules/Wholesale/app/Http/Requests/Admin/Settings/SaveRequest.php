<?php

namespace Modules\Wholesale\app\Http\Requests\Admin\Settings;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use Modules\Wholesale\app\Models\Fulfilment;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'enabled_methods' => ['nullable', 'array'],
            'enabled_methods.*' => ['string', Rule::in(Fulfilment::METHODS)],
            'pickup_hold_days' => ['required', 'integer', 'min:1', 'max:60'],
            'warehouse_name' => ['nullable', 'string', 'max:150'],
            'warehouse_address' => ['nullable', 'string', 'max:500'],
            'warehouse_phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'max_dispatch_document_mb' => ['required', 'integer', 'min:1', 'max:20'],
            'advance_percent' => ['required', 'numeric', 'min:0', 'max:100'],
            'max_receipt_mb' => ['required', 'integer', 'min:1', 'max:20'],
        ];
    }

    public function messages(): array
    {
        return [
            'enabled_methods.*.in' => translate('Choose local transport, Shiprocket or warehouse pickup'),
            'pickup_hold_days.required' => translate('Pickup hold days are required'),
            'pickup_hold_days.min' => translate('Hold the goods for at least one day'),
            'pickup_hold_days.max' => translate('Goods cannot be held for more than 60 days'),
            'warehouse_phone.regex' => translate('Warehouse phone must be 7 to 15 digits'),
            'max_dispatch_document_mb.required' => translate('Maximum document size is required'),
            'max_dispatch_document_mb.max' => translate('Maximum document size is 20 MB'),
            'advance_percent.required' => translate('Advance percentage is required'),
            'advance_percent.max' => translate('Advance cannot be more than 100 percent'),
            'max_receipt_mb.required' => translate('Maximum receipt size is required'),
            'max_receipt_mb.max' => translate('Maximum receipt size is 20 MB'),
        ];
    }
}
