<?php

namespace App\Http\Requests\Admin\QueueMonitor;

use App\Http\Requests\BaseRequest;

class JobRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'uuid' => ['required', 'uuid'],
        ];
    }

    public function messages(): array
    {
        return [
            'uuid.required' => translate('Job is required'),
            'uuid.uuid' => translate('Job is invalid'),
        ];
    }
}
