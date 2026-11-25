<?php

namespace App\Http\Requests\Customer\Creator;

use App\Http\Requests\BaseRequest;
use App\Services\New\Creator\CreatorSettingsService;

class ReelUploadRequest extends BaseRequest
{
    public function rules(): array
    {
        $settings = app(CreatorSettingsService::class);

        return [
            'video' => ['required', 'file', 'mimetypes:video/mp4,video/quicktime,video/webm', 'max:'.((int) $settings->value('max_reel_mb') * 1024)],
            'thumbnail' => ['nullable', 'file', 'image', 'mimes:jpg,jpeg,png,webp', 'max:5120'],
            'caption' => ['nullable', 'string', 'max:500'],
            'duration_seconds' => ['required', 'integer', 'min:1', 'max:'.(int) $settings->value('max_reel_seconds')],
            'product_ids' => ['nullable', 'array', 'max:'.(int) $settings->value('max_tags_per_reel')],
            'product_ids.*' => ['integer', 'min:1'],
        ];
    }

    public function messages(): array
    {
        return [
            'video.required' => translate('Video is required'),
            'video.mimetypes' => translate('Video must be an MP4, MOV or WebM file'),
            'video.max' => translate('Video is larger than the allowed size'),
            'thumbnail.image' => translate('Thumbnail must be an image'),
            'caption.max' => translate('Caption is too long'),
            'duration_seconds.required' => translate('Video duration is required'),
            'duration_seconds.max' => translate('Video is longer than the allowed duration'),
            'product_ids.max' => translate('You have tagged too many products'),
        ];
    }
}
