<?php

namespace Modules\AI\app\Http\Requests\Vendor\AiJob;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use Modules\AI\app\Services\New\Job\ImageJobService;

class ImageApproveRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'apply_to' => ['nullable', Rule::in([ImageJobService::APPLY_GALLERY, ImageJobService::APPLY_THUMBNAIL])],
        ];
    }

    public function messages(): array
    {
        return [
            'apply_to.in' => translate('Choose gallery or thumbnail'),
        ];
    }
}
