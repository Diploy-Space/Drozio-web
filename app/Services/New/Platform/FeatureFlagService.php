<?php

namespace App\Services\New\Platform;

use App\Models\FeatureFlag;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\Schema;

class FeatureFlagService extends BaseService
{
    private const CACHE_KEY = 'drojio_feature_flags';

    public function __construct(FeatureFlag $featureFlag)
    {
        parent::__construct($featureFlag);
    }

    public function getList(
        ?string $searchValue = null,
        int|string $dataLimit = DEFAULT_DATA_LIMIT,
        ?int $page = null,
        array $relations = [],
        array $withCount = [],
        array $filters = [],
        ?string $sortBy = null,
    ): Collection|LengthAwarePaginator {
        $query = $this->query()
            ->with($relations)
            ->withCount($withCount)
            ->when($searchValue, fn (Builder $builder) => $builder->where(function (Builder $inner) use ($searchValue): void {
                $inner->where('flag_key', 'like', "%{$searchValue}%")->orWhere('label', 'like', "%{$searchValue}%");
            }))
            ->orderBy('label');

        $this->applyFilters($query, $filters);

        return $dataLimit === 'all'
            ? $query->get()
            : $query->paginate(perPage: (int) $dataLimit, page: $page)
                ->appends($this->listQueryString($searchValue, $sortBy, $filters));
    }

    public function find(mixed $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function findBy(array $params, array $relations = []): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function updateStatus(mixed $id, bool $status, ?int $updatedBy = null): bool
    {
        $updated = (bool) $this->query()->where('id', $id)->update([
            'is_enabled' => $status,
            'updated_by' => $updatedBy,
            'updated_at' => now(),
        ]);

        $this->forgetCache();

        return $updated;
    }

    public function isEnabled(string $flagKey): bool
    {
        return (bool) ($this->enabledMap()[$flagKey] ?? false);
    }

    private function enabledMap(): array
    {
        if (! Schema::hasTable('drojio_feature_flags')) {
            return [];
        }

        return Cache::remember(
            self::CACHE_KEY,
            now()->addMinutes(10),
            fn () => $this->query()->pluck('is_enabled', 'flag_key')->map(fn ($value) => (bool) $value)->all(),
        );
    }

    private function forgetCache(): void
    {
        Cache::forget(self::CACHE_KEY);
    }
}
