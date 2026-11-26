<?php

namespace Modules\Wholesale\app\Http\Requests\Admin\Transporter;

use App\Http\Requests\BaseRequest;

class SaveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'max:150'],
            'phone' => ['nullable', 'string', 'regex:/^\+?[0-9]{7,15}$/'],
            'gst_number' => ['nullable', 'string', 'max:30'],
            'coverage' => ['nullable', 'string', 'max:255'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => translate('Transporter name is required'),
            'phone.regex' => translate('Transporter phone must be 7 to 15 digits'),
        ];
    }
}
