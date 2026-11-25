<?php

namespace App\Http\Requests\Customer\Creator;

use App\Http\Requests\BaseRequest;
use App\Models\ReelEvent;
use Illuminate\Validation\Rule;

class EventRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'type' => ['required', Rule::in(ReelEvent::TYPES)],
            'product_id' => ['nullable', 'integer', 'min:1', 'required_if:type,product_click'],
            'comment' => ['nullable', 'string', 'max:300', 'required_if:type,comment'],
        ];
    }

    public function messages(): array
    {
        return [
            'type.required' => translate('Event type is required'),
            'type.in' => translate('Event type is not supported'),
            'product_id.required_if' => translate('Product is required for a product click'),
            'comment.required_if' => translate('Comment text is required'),
            'comment.max' => translate('Comment is too long'),
        ];
    }
}
