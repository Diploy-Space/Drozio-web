<?php

namespace Modules\AI\app\Http\Requests\Vendor\AiJob;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use Modules\AI\app\Services\New\Job\AiJobSettingsService;
use Modules\AI\app\Services\New\Job\Drivers\OpenAiImageDriver;

class ImageCreateRequest extends BaseRequest
{
    public function rules(): array
    {
        $maxKb = (int) app(AiJobSettingsService::class)->value('max_image_mb') * 1024;

        return [
            'image' => ['required', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKb],
            'mode' => ['nullable', Rule::in(OpenAiImageDriver::MODES)],
            'product_id' => ['nullable', 'integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.required' => translate('Product image is required'),
            'image.image' => translate('The file must be an image'),
            'image.mimes' => translate('Image must be a JPG, PNG or WebP file'),
            'image.max' => translate('Image is larger than the allowed size'),
            'mode.in' => translate('Enhancement mode is not supported'),
            'product_id.integer' => translate('Product is invalid'),
        ];
    }
}
