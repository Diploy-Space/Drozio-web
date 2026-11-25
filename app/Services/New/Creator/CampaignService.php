<?php

namespace App\Services\New\Creator;

use App\Models\CreatorCampaign;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;

class CampaignService extends BaseService
{
    private const FIELDS = ['name', 'description', 'bonus_rate_percent', 'starts_at', 'ends_at', 'is_active'];

    public function __construct(CreatorCampaign $creatorCampaign)
    {
        parent::__construct($creatorCampaign);
    }

    public function getList(): Collection
    {
        return $this->query()->orderByDesc('starts_at')->get();
    }

    public function find(mixed $id): ?Model
    {
        return $this->query()->find($id);
    }

    public function create(array $data): ?Model
    {
        return $this->query()->create(array_intersect_key($data, array_flip(self::FIELDS)));
    }

    public function update(mixed $id, array $data): ?Model
    {
        $campaign = $this->query()->find($id);

        if ($campaign === null) {
            return null;
        }

        $campaign->update(array_intersect_key($data, array_flip(self::FIELDS)));

        return $campaign->refresh();
    }

    public function delete(mixed $id): bool
    {
        return (bool) $this->query()->where('id', $id)->delete();
    }
}
