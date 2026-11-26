<?php

namespace App\Services\New\Creator;

use App\Services\New\BusinessSettingService;

class CreatorSettingsService
{
    private const SETTING_KEY = 'drojio_creator_settings';

    private const DEFAULTS = [
        'auto_approve_creators' => false,
        'auto_approve_reels' => false,
        'hold_days' => 60,
        'attribution_window_days' => 7,
        'max_affiliate_rate' => 20.0,
        'min_payout_amount' => 500.0,
        'max_reel_mb' => 50,
        'max_reel_seconds' => 90,
        'max_tags_per_reel' => 5,
    ];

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
        return $this->businessSettingService->updateOrInsert(
            params: ['type' => self::SETTING_KEY],
            data: ['value' => json_encode(array_merge($this->get(), array_intersect_key($input, self::DEFAULTS)))],
        );
    }
}
