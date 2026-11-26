<?php

namespace Modules\Wholesale\app\Services\New;

use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Wholesale\app\Models\Transporter;

class TransporterService extends BaseService
{
    public function __construct(Transporter $transporter)
    {
        parent::__construct($transporter);
    }

    public function getList(?string $searchValue = null, int $dataLimit = 25, ?int $page = null, array $filters = []): LengthAwarePaginator
    {
        $query = $this->query()
            ->when($searchValue, fn (Builder $builder) => $builder->where('name', 'like', "%{$searchValue}%"))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $query->paginate(perPage: $dataLimit, page: $page)->appends($this->listQueryString($searchValue, null, $filters));
    }

    public function getAvailableForSeller(int $sellerId): Collection
    {
        return $this->query()
            ->where('is_active', true)
            ->where(fn (Builder $builder) => $builder->whereNull('seller_id')->orWhere('seller_id', $sellerId))
            ->orderBy('name')
            ->get();
    }

    public function findAvailableForSeller(int $id, int $sellerId): ?Model
    {
        return $this->getAvailableForSeller($sellerId)->firstWhere('id', $id);
    }

    public function find(mixed $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function create(array $data): ?Model
    {
        return $this->query()->create($data);
    }

    public function update(mixed $id, array $data): ?Model
    {
        $record = $this->find($id);

        if ($record === null) {
            return null;
        }

        $record->update($data);

        return $record->refresh();
    }

    public function delete(mixed $id): bool
    {
        $record = $this->find($id);

        return $record !== null && (bool) $record->delete();
    }
}
