<?php

namespace Modules\Wholesale\app\Http\Requests\Customer\Payment;

use App\Http\Requests\BaseRequest;
use Modules\Wholesale\app\Services\New\SettingsService;

class SubmitRequest extends BaseRequest
{
    public function __construct(private readonly SettingsService $settings) {}

    public function rules(): array
    {
        $maxKb = (int) $this->settings->value('max_receipt_mb') * 1024;

        return [
            'amount' => ['required', 'numeric', 'gt:0', 'max:999999999'],
            'utr_reference' => ['required', 'string', 'min:6', 'max:80', 'regex:/^[A-Za-z0-9\-\/]+$/'],
            'payment_date' => ['required', 'date', 'before_or_equal:today'],
            'receipt' => ['required', 'file', 'mimes:pdf,jpg,jpeg,png', "max:{$maxKb}"],
            'note' => ['nullable', 'string', 'max:500'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => translate('Amount is required'),
            'amount.gt' => translate('Amount must be more than zero'),
            'utr_reference.required' => translate('UTR or transaction reference is required'),
            'utr_reference.min' => translate('UTR or transaction reference is too short'),
            'utr_reference.regex' => translate('UTR may contain only letters, numbers, dashes and slashes'),
            'payment_date.required' => translate('Payment date is required'),
            'payment_date.before_or_equal' => translate('Payment date cannot be in the future'),
            'receipt.required' => translate('Upload the payment receipt'),
            'receipt.mimes' => translate('Receipt must be a PDF or an image'),
            'receipt.max' => translate('Receipt file is too large'),
        ];
    }
}
