<?php

namespace App\Services\New\QuickDelivery;

use App\Models\QuickServiceZone;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class QuickServiceZoneService extends BaseService
{
    private const FIELDS = [
        'name', 'is_active', 'radius_km', 'pincodes', 'opens_at', 'closes_at', 'timezone',
        'delivery_target_minutes', 'minutes_per_km', 'rider_buffer_minutes',
        'base_fee', 'per_km_fee', 'free_delivery_over', 'min_order_amount',
    ];

    public function __construct(QuickServiceZone $serviceZone)
    {
        parent::__construct($serviceZone);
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
            ->when($searchValue, fn (Builder $builder) => $builder->where('name', 'like', "%{$searchValue}%"))
            ->latest('id');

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

    public function create(array $data): ?Model
    {
        return $this->query()->create($this->attributes($data));
    }

    public function update(mixed $id, array $data): ?Model
    {
        $zone = $this->query()->find($id);

        if ($zone === null) {
            return null;
        }

        $zone->update($this->attributes($data));

        return $zone->refresh();
    }

    public function updateStatus(mixed $id, bool $status): bool
    {
        return (bool) $this->query()->where('id', $id)->update(['is_active' => $status]);
    }

    public function delete(mixed $id): bool
    {
        return DB::transaction(fn () => (bool) $this->query()->where('id', $id)->delete());
    }

    public function resolveForStore(?QuickServiceZone $zone): QuickServiceZone
    {
        return $zone ?? new QuickServiceZone([
            'name' => 'Default',
            'is_active' => true,
            'radius_km' => (float) config('quick_delivery.default_radius_km', 5),
            'opens_at' => config('quick_delivery.default_opens_at', '08:00:00'),
            'closes_at' => config('quick_delivery.default_closes_at', '22:00:00'),
            'timezone' => config('app.timezone', 'UTC'),
            'delivery_target_minutes' => (int) config('quick_delivery.default_target_minutes', 30),
            'minutes_per_km' => (int) config('quick_delivery.default_minutes_per_km', 4),
            'rider_buffer_minutes' => (int) config('quick_delivery.default_rider_buffer_minutes', 5),
            'base_fee' => 0,
            'per_km_fee' => 0,
            'min_order_amount' => 0,
        ]);
    }

    public function calculateDeliveryFee(QuickServiceZone $zone, ?float $distanceKm, float $subtotal): string
    {
        if ($zone->free_delivery_over !== null && $subtotal >= (float) $zone->free_delivery_over) {
            return '0.00';
        }

        return number_format((float) $zone->base_fee + (float) $zone->per_km_fee * ($distanceKm ?? 0), 2, '.', '');
    }

    private function attributes(array $data): array
    {
        $values = array_intersect_key($data, array_flip(self::FIELDS));

        if (isset($values['pincodes']) && is_string($values['pincodes'])) {
            $values['pincodes'] = array_values(array_filter(array_map('trim', preg_split('/[\s,]+/', $values['pincodes']))));
        }

        return array_filter($values, static fn ($value) => $value !== null);
    }
}
