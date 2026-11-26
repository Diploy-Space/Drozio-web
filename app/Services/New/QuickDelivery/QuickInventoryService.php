<?php

namespace App\Services\New\QuickDelivery;

use App\Enums\BusinessModule;
use App\Models\QuickInventory;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class QuickInventoryService extends BaseService
{
    public function __construct(QuickInventory $quickInventory)
    {
        parent::__construct($quickInventory);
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
            ->when($searchValue, fn (Builder $builder) => $builder->whereHas('product', fn (Builder $product) => $product->where('name', 'like', "%{$searchValue}%")))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $dataLimit === 'all'
            ? $query->get()
            : $query->paginate(perPage: (int) $dataLimit, page: $page)
                ->appends($this->listQueryString($searchValue, $sortBy, $filters));
    }

    public function getAvailableList(int $quickStoreId, ?string $searchValue = null, int $dataLimit = 20, ?int $page = null, ?int $categoryId = null): LengthAwarePaginator
    {
        return $this->availableQuery()
            ->where('quick_store_id', $quickStoreId)
            ->with('product')
            ->when($searchValue, fn (Builder $builder) => $builder->whereHas('product', fn (Builder $product) => $product->where('name', 'like', "%{$searchValue}%")))
            ->when($categoryId, fn (Builder $builder) => $builder->whereHas('product', fn (Builder $product) => $product->where('category_id', $categoryId)))
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function findAvailable(int $productId, ?int $quickStoreId = null, array $relations = ['product', 'quickStore.shop']): ?Model
    {
        return $this->availableQuery()
            ->with($relations)
            ->where('product_id', $productId)
            ->when($quickStoreId, fn (Builder $builder) => $builder->where('quick_store_id', $quickStoreId))
            ->first();
    }

    public function findBy(array $params, array $relations = []): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function create(array $data): ?Model
    {
        return $this->query()->updateOrCreate(
            ['quick_store_id' => $data['quick_store_id'], 'product_id' => $data['product_id']],
            array_filter([
                'stock_quantity' => isset($data['stock_quantity']) ? (int) $data['stock_quantity'] : null,
                'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : null,
            ], static fn ($value) => $value !== null),
        );
    }

    public function update(mixed $id, array $data): ?Model
    {
        $inventory = $this->query()->find($id);

        if ($inventory === null) {
            return null;
        }

        $inventory->update(array_filter([
            'stock_quantity' => isset($data['stock_quantity']) ? max((int) $data['stock_quantity'], $inventory->reserved_quantity) : null,
            'is_active' => isset($data['is_active']) ? (bool) $data['is_active'] : null,
        ], static fn ($value) => $value !== null));

        return $inventory->refresh();
    }

    public function delete(mixed $id): bool
    {
        return (bool) $this->query()->where('id', $id)->where('reserved_quantity', 0)->delete();
    }

    private function availableQuery(): Builder
    {
        return $this->query()
            ->where('is_active', true)
            ->whereColumn('stock_quantity', '>', 'reserved_quantity')
            ->whereHas('product', fn (Builder $product) => $product->active()->businessModule(BusinessModule::RETAIL));
    }
}
