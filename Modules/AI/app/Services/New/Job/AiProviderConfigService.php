<?php

namespace Modules\AI\app\Services\New\Job;

use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\AI\app\Models\AiProviderConfig;

class AiProviderConfigService extends BaseService
{
    public const DRIVER_OPENAI_IMAGES = 'openai_images';

    public const DRIVERS = [self::DRIVER_OPENAI_IMAGES];

    public function __construct(AiProviderConfig $aiProviderConfig)
    {
        parent::__construct($aiProviderConfig);
    }

    public function getList(array $filters = []): Collection
    {
        $query = $this->query()->orderBy('capability')->orderBy('driver');

        $this->applyFilters($query, $filters);

        return $query->get();
    }

    public function findBy(array $params, array $relations = []): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function findActive(string $capability): ?Model
    {
        return $this->findBy(['capability' => $capability, 'is_active' => true]);
    }

    public function save(string $capability, string $driver, array $data): Model
    {
        $existing = $this->findBy(['capability' => $capability, 'driver' => $driver]);
        $attributes = [
            'model' => $data['model'] ?? $existing?->model,
            'is_active' => (bool) ($data['is_active'] ?? false),
            'cost_per_job' => $data['cost_per_job'] ?? $existing?->cost_per_job ?? 0,
            'currency' => strtoupper($data['currency'] ?? $existing?->currency ?? 'USD'),
            'settings' => $data['settings'] ?? $existing?->settings,
        ];

        if (($data['api_key'] ?? '') !== '') {
            $attributes['api_key'] = $data['api_key'];
        }

        if ($attributes['is_active']) {
            $this->query()->where('capability', $capability)->where('driver', '!=', $driver)->update(['is_active' => false]);
        }

        return $this->query()->updateOrCreate(['capability' => $capability, 'driver' => $driver], $attributes);
    }
}
