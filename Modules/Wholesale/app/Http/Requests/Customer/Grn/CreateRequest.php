<?php

namespace Modules\Wholesale\app\Http\Requests\Customer\Grn;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Validator;

class CreateRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'warehouse_name' => ['nullable', 'string', 'max:150'],
            'receiver_name' => ['required', 'string', 'max:120'],
            'receiver_phone' => ['required', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'received_at' => ['nullable', 'date', 'before_or_equal:now'],
            'remarks' => ['nullable', 'string', 'max:500'],
            'items' => ['required', 'array', 'min:1', 'max:200'],
            'items.*.order_detail_id' => ['required', 'integer'],
            'items.*.dispatched_qty' => ['required', 'integer', 'min:1'],
            'items.*.received_qty' => ['required', 'integer', 'min:0'],
            'items.*.accepted_qty' => ['required', 'integer', 'min:0'],
            'items.*.damaged_qty' => ['nullable', 'integer', 'min:0'],
            'items.*.rejected_qty' => ['nullable', 'integer', 'min:0'],
            'items.*.remarks' => ['nullable', 'string', 'max:300'],
            'attachments' => ['nullable', 'array', 'max:8'],
            'attachments.*' => ['file', 'mimes:pdf,jpg,jpeg,png', 'max:5120'],
        ];
    }

    public function messages(): array
    {
        return [
            'receiver_name.required' => translate('Receiver name is required'),
            'receiver_phone.required' => translate('Receiver phone is required'),
            'receiver_phone.regex' => translate('Receiver phone must be 7 to 15 digits'),
            'received_at.before_or_equal' => translate('Goods cannot be received in the future'),
            'items.required' => translate('Add at least one received item'),
            'items.*.order_detail_id.required' => translate('Each item needs its order line'),
            'items.*.dispatched_qty.required' => translate('Dispatched quantity is required'),
            'items.*.dispatched_qty.min' => translate('Dispatched quantity must be at least 1'),
            'items.*.received_qty.required' => translate('Received quantity is required'),
            'items.*.accepted_qty.required' => translate('Accepted quantity is required'),
            'attachments.max' => translate('No more than 8 attachments are allowed'),
            'attachments.*.mimes' => translate('Evidence must be a PDF or an image'),
            'attachments.*.max' => translate('Evidence files must be 5 MB or smaller'),
        ];
    }

    public function after(): array
    {
        return [function (Validator $validator): void {
            foreach ((array) $this->input('items', []) as $index => $item) {
                $dispatched = (int) ($item['dispatched_qty'] ?? 0);
                $received = (int) ($item['received_qty'] ?? 0);

                if ($received > $dispatched) {
                    $validator->errors()->add("items.{$index}.received_qty", translate('Received quantity cannot exceed the dispatched quantity'));
                }

                if ((int) ($item['accepted_qty'] ?? 0) + (int) ($item['damaged_qty'] ?? 0) + (int) ($item['rejected_qty'] ?? 0) !== $received) {
                    $validator->errors()->add("items.{$index}.accepted_qty", translate('Accepted, damaged and rejected quantities must add up to the received quantity'));
                }
            }
        }];
    }
}
