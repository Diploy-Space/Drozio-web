<?php

namespace Modules\AI\app\Http\Requests\Vendor\AiJob;

use App\Http\Requests\BaseRequest;
use Modules\AI\app\Services\New\Job\AiJobSettingsService;

class CatalogueCreateRequest extends BaseRequest
{
    public function rules(): array
    {
        $maxKb = (int) app(AiJobSettingsService::class)->value('max_image_mb') * 1024;

        return [
            'image' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:'.$maxKb],
            'notes' => ['nullable', 'string', 'max:1000'],
            'name_hint' => ['nullable', 'string', 'max:150'],
            'category_hint' => ['nullable', 'string', 'max:100'],
            'language' => ['nullable', 'string', 'max:30'],
        ];
    }

    public function messages(): array
    {
        return [
            'image.image' => translate('The file must be an image'),
            'image.mimes' => translate('Image must be a JPG, PNG or WebP file'),
            'image.max' => translate('Image is larger than the allowed size'),
            'notes.max' => translate('Notes are too long'),
            'name_hint.max' => translate('Product name hint is too long'),
        ];
    }
}
