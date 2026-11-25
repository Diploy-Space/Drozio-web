<?php

namespace Modules\AI\app\Services\New\Job;

use App\Services\New\BusinessSettingService;

class AiJobSettingsService
{
    private const SETTING_KEY = 'drojio_ai_job_settings';

    private const DEFAULTS = [
        'monthly_credits' => 100,
        'image_job_credits' => 5,
        'catalogue_job_credits' => 1,
        'catalogue_job_cost' => 0.002,
        'max_regenerations' => 3,
        'max_image_mb' => 8,
        'image_output_size' => '1024x1024',
    ];

    public const OUTPUT_SIZES = ['1024x1024', '1536x1024', '1024x1536'];

    public function __construct(private readonly BusinessSettingService $businessSettingService) {}

    public function get(): array
    {
        $stored = $this->businessSettingService->getValueByType(self::SETTING_KEY, []);

        return array_merge(self::DEFAULTS, is_array($stored) ? $stored : []);
    }

    public function value(string $key): mixed
    {
        return $this->get()[$key] ?? null;
    }

    public function save(array $input): bool
    {
        $values = array_intersect_key($input, self::DEFAULTS);

        return $this->businessSettingService->updateOrInsert(
            params: ['type' => self::SETTING_KEY],
            data: ['value' => json_encode(array_merge($this->get(), $values))],
        );
    }
}
