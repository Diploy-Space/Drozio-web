<?php

namespace App\Http\Requests\Deliveryman\Rider;

use App\Http\Requests\BaseRequest;

class ProofRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'image' => ['nullable', 'array', 'max:5'],
            'image.*' => ['file', 'mimes:jpg,jpeg,png,webp', 'max:'.getFileUploadMaxSize(unit: 'kb')],
            'failure_reason' => ['nullable', 'string', 'min:3', 'max:255', 'required_without:image'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.max' => translate('You can upload at most 5 photos'),
            'image.*.mimes' => translate('Photo must be a valid image'),
            'failure_reason.required_without' => translate('Send a photo or a failure reason'),
            'failure_reason.min' => translate('Reason is too short'),
            'failure_reason.max' => translate('Reason is too long'),
        ];
    }
}
