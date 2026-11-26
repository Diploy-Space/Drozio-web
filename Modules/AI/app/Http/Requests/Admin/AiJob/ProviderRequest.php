<?php

namespace Modules\AI\app\Http\Requests\Admin\AiJob;

use App\Http\Requests\BaseRequest;
use Illuminate\Validation\Rule;
use Modules\AI\app\Services\New\Job\AiProviderConfigService;

class ProviderRequest extends BaseRequest
{
    public function rules(): array
    {
        return [
            'driver' => ['required', Rule::in(AiProviderConfigService::DRIVERS)],
            'model' => ['nullable', 'string', 'max:80', 'regex:/^[A-Za-z0-9._-]+$/'],
            'api_key' => ['nullable', 'string', 'max:500'],
            'is_active' => ['nullable', 'boolean'],
            'cost_per_job' => ['required', 'numeric', 'min:0', 'max:1000'],
            'currency' => ['required', 'alpha', 'size:3'],
            'quality' => ['nullable', Rule::in(['low', 'medium', 'high'])],
        ];
    }

    public function messages(): array
    {
        return [
            'driver.in' => translate('Provider is not supported'),
            'model.regex' => translate('Model name is invalid'),
            'cost_per_job.required' => translate('Cost per job is required'),
            'currency.size' => translate('Currency must be a 3 letter code'),
            'quality.in' => translate('Quality must be low, medium or high'),
        ];
    }
}
