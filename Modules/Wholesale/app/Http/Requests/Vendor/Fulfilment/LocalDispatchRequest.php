<?php

namespace Modules\Wholesale\app\Http\Requests\Vendor\Fulfilment;

use App\Http\Requests\BaseRequest;
use Modules\Wholesale\app\Services\New\SettingsService;

class LocalDispatchRequest extends BaseRequest
{
    public function __construct(private readonly SettingsService $settings) {}

    public function rules(): array
    {
        $maxKb = (int) $this->settings->value('max_dispatch_document_mb') * 1024;

        return [
            'transporter_id' => ['nullable', 'integer', 'required_without:transporter_name'],
            'transporter_name' => ['nullable', 'string', 'max:150', 'required_without:transporter_id'],
            'driver_name' => ['required', 'string', 'max:120'],
            'driver_phone' => ['required', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'vehicle_number' => ['required', 'string', 'max:30'],
            'lr_number' => ['required', 'string', 'max:60'],
            'dispatch_date' => ['required', 'date'],
            'expected_delivery_date' => ['required', 'date', 'after_or_equal:dispatch_date'],
            'transport_charges' => ['nullable', 'numeric', 'min:0', 'max:9999999'],
            'dispatch_document' => ['nullable', 'file', 'mimes:pdf,jpg,jpeg,png', "max:{$maxKb}"],
        ];
    }

    public function messages(): array
    {
        return [
            'transporter_id.required_without' => translate('Select a transporter or enter its name'),
            'transporter_name.required_without' => translate('Select a transporter or enter its name'),
            'driver_name.required' => translate('Driver name is required'),
            'driver_phone.required' => translate('Driver phone is required'),
            'driver_phone.regex' => translate('Driver phone must be 7 to 15 digits'),
            'vehicle_number.required' => translate('Vehicle number is required'),
            'lr_number.required' => translate('LR or bilty number is required'),
            'dispatch_date.required' => translate('Dispatch date is required'),
            'dispatch_date.date' => translate('Dispatch date is not valid'),
            'expected_delivery_date.required' => translate('Expected delivery date is required'),
            'expected_delivery_date.after_or_equal' => translate('Expected delivery cannot be before the dispatch date'),
            'transport_charges.min' => translate('Transport charges cannot be negative'),
            'dispatch_document.mimes' => translate('Dispatch document must be a PDF or an image'),
            'dispatch_document.max' => translate('Dispatch document is too large'),
        ];
    }
}
