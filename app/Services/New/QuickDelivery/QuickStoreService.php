<?php

namespace App\Services\New\QuickDelivery;

use App\Models\QuickStore;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Carbon;

class QuickStoreService extends BaseService
{
    private const FIELDS = [
        'shop_id', 'service_zone_id', 'latitude', 'longitude', 'pincode', 'is_enabled',
        'is_accepting_orders', 'opens_at', 'closes_at', 'prep_time_minutes', 'radius_km',
    ];

    public function __construct(
        QuickStore $quickStore,
        private readonly QuickDistanceService $distanceService,
        private readonly QuickServiceZoneService $zoneService,
    ) {
        parent::__construct($quickStore);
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
                $inner->where('pincode', 'like', "%{$searchValue}%")
                    ->orWhereHas('shop', fn (Builder $shop) => $shop->where('name', 'like', "%{$searchValue}%"));
            }))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $dataLimit === 'all'
            ? $query->get()
            : $query->paginate(perPage: (int) $dataLimit, page: $page)
                ->appends($this->listQueryString($searchValue, $sortBy, $filters));
    }

    public function find(mixed $id, array $relations = ['shop', 'serviceZone']): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function findBy(array $params, array $relations = ['shop', 'serviceZone']): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function create(array $data): ?Model
    {
        return $this->query()->updateOrCreate(
            ['shop_id' => $data['shop_id']],
            $this->attributes($data),
        );
    }

    public function update(mixed $id, array $data): ?Model
    {
        $store = $this->query()->find($id);

        if ($store === null) {
            return null;
        }

        $store->update($this->attributes($data));

        return $store->refresh();
    }

    public function updateStatus(mixed $id, bool $status): bool
    {
        return (bool) $this->query()->where('id', $id)->update(['is_enabled' => $status]);
    }

    public function updateBy(array $params, array $data): ?Model
    {
        $query = $this->query();

        $this->applyFilters($query, $params);

        $store = $query->first();

        if ($store === null) {
            return null;
        }

        $store->update($this->attributes($data));

        return $store->refresh();
    }

    public function delete(mixed $id): bool
    {
        return (bool) $this->query()->where('id', $id)->delete();
    }

    public function isOpenNow(QuickStore $store, ?Carbon $now = null): bool
    {
        $zone = $this->zoneService->resolveForStore($store->serviceZone);
        $timezone = $zone->timezone ?: config('app.timezone', 'UTC');
        $current = ($now ?? now())->copy()->setTimezone($timezone)->format('H:i:s');
        $opensAt = $store->opens_at ?: $zone->opens_at;
        $closesAt = $store->closes_at ?: $zone->closes_at;

        return $opensAt <= $closesAt
            ? $current >= $opensAt && $current < $closesAt
            : $current >= $opensAt || $current < $closesAt;
    }

    public function getServiceable(?float $latitude, ?float $longitude, ?string $pincode, int $limit = 50): Collection
    {
        $hasCoordinates = $latitude !== null && $longitude !== null && $this->distanceService->isValidCoordinate($latitude, $longitude);

        if (! $hasCoordinates && ($pincode === null || $pincode === '')) {
            return new Collection();
        }

        $maxRadius = (float) max(
            (float) config('quick_delivery.default_radius_km', 5),
            (float) ($this->zoneMaxRadius() ?? 0),
            (float) ($this->query()->max('radius_km') ?? 0),
        );

        $query = $this->query()
            ->with(['shop', 'serviceZone'])
            ->where('is_enabled', true)
            ->where('is_accepting_orders', true)
            ->whereHas('shop.seller', fn (Builder $seller) => $seller->where('status', 'approved'))
            ->whereHas('inventory', fn (Builder $inventory) => $inventory->where('is_active', true)->whereColumn('stock_quantity', '>', 'reserved_quantity'));

        if ($hasCoordinates) {
            $box = $this->distanceService->boundingBox($latitude, $longitude, $maxRadius);
            $query->whereBetween('latitude', [$box['min_latitude'], $box['max_latitude']])
                ->whereBetween('longitude', [$box['min_longitude'], $box['max_longitude']]);
        } else {
            $query->where('pincode', $pincode);
        }

        return $query->limit($limit * 4)->get()
            ->map(function (QuickStore $store) use ($hasCoordinates, $latitude, $longitude): QuickStore {
                $zone = $this->zoneService->resolveForStore($store->serviceZone);
                $store->setAttribute('effective_zone', $zone);
                $store->setAttribute('distance_km', $hasCoordinates
                    ? round($this->distanceService->kilometres($latitude, $longitude, $store->latitude, $store->longitude), 2)
                    : null);

                return $store;
            })
            ->filter(function (QuickStore $store) use ($hasCoordinates): bool {
                $zone = $store->effective_zone;

                if ($store->serviceZone !== null && ! $zone->is_active) {
                    return false;
                }

                if (! $this->isOpenNow($store)) {
                    return false;
                }

                $radius = $store->radius_km ?? $zone->radius_km;

                return ! $hasCoordinates || $store->distance_km <= $radius;
            })
            ->sortBy(fn (QuickStore $store) => $store->distance_km ?? 0)
            ->take($limit)
            ->values();
    }

    public function estimateDeliveryMinutes(QuickStore $store, ?float $distanceKm): array
    {
        $zone = $this->zoneService->resolveForStore($store->serviceZone);
        $travelKm = $distanceKm ?? ((float) ($store->radius_km ?? $zone->radius_km)) / 2;
        $minutes = (int) ceil($store->prep_time_minutes + $zone->rider_buffer_minutes + $travelKm * $zone->minutes_per_km);

        return [
            'estimated_minutes' => $minutes,
            'target_minutes' => $zone->delivery_target_minutes,
            'within_target' => $minutes <= $zone->delivery_target_minutes,
        ];
    }

    private function zoneMaxRadius(): ?float
    {
        $zone = $this->zoneService->getList(dataLimit: 'all', filters: ['is_active' => true]);

        return $zone->max('radius_km');
    }

    private function attributes(array $data): array
    {
        return array_filter(
            array_intersect_key($data, array_flip(self::FIELDS)),
            static fn ($value) => $value !== null,
        );
    }
}
