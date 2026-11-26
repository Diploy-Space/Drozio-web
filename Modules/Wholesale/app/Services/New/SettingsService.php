<?php

namespace Modules\Wholesale\app\Services\New;

use App\Services\New\BusinessSettingService;
use Modules\Wholesale\app\Models\Fulfilment;

class SettingsService
{
    private const SETTING_KEY = 'drojio_wholesale_settings';

    private const DEFAULTS = [
        'enabled_methods' => Fulfilment::METHODS,
        'pickup_hold_days' => 7,
        'warehouse_name' => '',
        'warehouse_address' => '',
        'warehouse_phone' => '',
        'max_dispatch_document_mb' => 5,
        'advance_percent' => 0,
        'max_receipt_mb' => 5,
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

    public function isMethodEnabled(string $method): bool
    {
        return in_array($method, (array) $this->value('enabled_methods'), true);
    }

    public function save(array $input): bool
    {
        return $this->businessSettingService->updateOrInsert(
            params: ['type' => self::SETTING_KEY],
            data: ['value' => json_encode(array_merge($this->get(), array_intersect_key($input, self::DEFAULTS)))],
        );
    }
}
