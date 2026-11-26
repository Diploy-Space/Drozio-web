<?php

namespace App\Http\Requests\Customer\Rewards;

use App\Http\Requests\BaseRequest;

class LedgerRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'limit' => ['nullable', 'integer', 'min:1', 'max:100'],
            'offset' => ['nullable', 'integer', 'min:1'],
            'entry_type' => ['nullable', 'in:credit,debit'],
            'start_date' => ['nullable', 'date'],
            'end_date' => ['nullable', 'date', 'after_or_equal:start_date'],
        ];
    }

    public function messages(): array
    {
        return [
            'limit.max' => translate('Limit cannot exceed 100'),
            'entry_type.in' => translate('Entry type must be credit or debit'),
            'start_date.date' => translate('Start date is invalid'),
            'end_date.date' => translate('End date is invalid'),
            'end_date.after_or_equal' => translate('End date must be on or after the start date'),
        ];
    }
}
