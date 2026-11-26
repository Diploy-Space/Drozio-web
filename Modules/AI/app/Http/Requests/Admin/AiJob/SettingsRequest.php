<?php

namespace Modules\AI\app\Http\Requests\Admin\AiJob;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use Modules\AI\app\Services\New\Job\AiJobSettingsService;

class SettingsRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'monthly_credits' => ['required', 'integer', 'min:0', 'max:1000000'],
            'image_job_credits' => ['required', 'integer', 'min:0', 'max:1000'],
            'catalogue_job_credits' => ['required', 'integer', 'min:0', 'max:1000'],
            'catalogue_job_cost' => ['required', 'numeric', 'min:0', 'max:100'],
            'max_regenerations' => ['required', 'integer', 'min:0', 'max:20'],
            'max_image_mb' => ['required', 'integer', 'min:1', 'max:20'],
            'image_output_size' => ['required', Rule::in(AiJobSettingsService::OUTPUT_SIZES)],
        ];
    }

    public function messages(): array
    {
        return [
            'monthly_credits.required' => translate('Monthly credits are required'),
            'image_job_credits.required' => translate('Image job credits are required'),
            'catalogue_job_credits.required' => translate('Catalogue job credits are required'),
            'catalogue_job_cost.required' => translate('Catalogue job cost is required'),
            'max_regenerations.required' => translate('Regeneration limit is required'),
            'max_image_mb.required' => translate('Maximum image size is required'),
            'max_image_mb.max' => translate('Maximum image size cannot exceed 20 MB'),
            'image_output_size.in' => translate('Output size is not supported'),
        ];
    }
}
