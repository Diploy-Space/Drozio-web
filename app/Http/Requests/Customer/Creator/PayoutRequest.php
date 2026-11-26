<?php

namespace App\Http\Requests\Customer\Creator;

use App\Http\Requests\BaseRequest;
use App\Models\CreatorPayout;
use Illuminate\Validation\Rule;

class PayoutRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'amount' => ['required', 'numeric', 'min:1', 'max:10000000'],
            'method' => ['required', Rule::in([CreatorPayout::METHOD_WALLET, CreatorPayout::METHOD_BANK])],
            'details' => ['nullable', 'array', 'required_if:method,'.CreatorPayout::METHOD_BANK],
            'details.account_name' => ['required_if:method,'.CreatorPayout::METHOD_BANK, 'nullable', 'string', 'max:100'],
            'details.bank_name' => ['required_if:method,'.CreatorPayout::METHOD_BANK, 'nullable', 'string', 'max:100'],
            'details.account_number' => ['required_if:method,'.CreatorPayout::METHOD_BANK, 'nullable', 'string', 'max:40'],
            'details.routing_code' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'amount.required' => translate('Amount is required'),
            'amount.min' => translate('Amount is too small'),
            'method.required' => translate('Payout method is required'),
            'method.in' => translate('Payout method is not supported'),
            'details.required_if' => translate('Bank details are required for a bank transfer'),
            'details.account_name.required_if' => translate('Account name is required'),
            'details.bank_name.required_if' => translate('Bank name is required'),
            'details.account_number.required_if' => translate('Account number is required'),
        ];
    }
}
