<?php

namespace Modules\AI\app\Http\Requests\Vendor\AiJob;

use App\Http\Requests\BaseRequest;

class CatalogueUpdateRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'title' => ['sometimes', 'string', 'min:3', 'max:120'],
            'description' => ['sometimes', 'string', 'max:5000'],
            'brand' => ['sometimes', 'nullable', 'string', 'max:191'],
            'category_id' => ['sometimes', 'nullable', 'integer', 'min:1'],
            'attributes' => ['sometimes', 'array', 'max:15'],
            'attributes.*.name' => ['required_with:attributes', 'string', 'max:60'],
            'attributes.*.value' => ['required_with:attributes', 'string', 'max:120'],
            'tags' => ['sometimes', 'array', 'max:8'],
            'tags.*' => ['string', 'max:40'],
            'extracted' => ['sometimes', 'array'],
        ];
    }

    public function messages(): array
    {
        return [
            'title.min' => translate('Title is too short'),
            'title.max' => translate('Title cannot exceed 120 characters'),
            'description.max' => translate('Description is too long'),
            'attributes.max' => translate('You can add at most 15 attributes'),
            'attributes.*.name.required_with' => translate('Attribute name is required'),
            'attributes.*.value.required_with' => translate('Attribute value is required'),
            'tags.max' => translate('You can add at most 8 tags'),
        ];
    }
}
