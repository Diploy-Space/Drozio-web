<?php

namespace App\Services\New\Creator;

use App\Models\CreatorFollow;
use App\Models\CreatorProfile;
use App\Services\BaseService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class CreatorFollowService extends BaseService
{
    public function __construct(CreatorFollow $creatorFollow)
    {
        parent::__construct($creatorFollow);
    }

    public function isFollowing(int $creatorId, int $userId): bool
    {
        return $this->query()->where('creator_id', $creatorId)->where('user_id', $userId)->exists();
    }

    public function follow(int $creatorId, int $userId): bool
    {
        return DB::transaction(function () use ($creatorId, $userId): bool {
            try {
                $this->query()->create(['creator_id' => $creatorId, 'user_id' => $userId]);
            } catch (UniqueConstraintViolationException) {
                return false;
            }

            $this->recount($creatorId);

            return true;
        });
    }

    public function unfollow(int $creatorId, int $userId): bool
    {
        return DB::transaction(function () use ($creatorId, $userId): bool {
            $deleted = $this->query()->where('creator_id', $creatorId)->where('user_id', $userId)->delete();

            if ($deleted > 0) {
                $this->recount($creatorId);
            }

            return $deleted > 0;
        });
    }

    private function recount(int $creatorId): void
    {
        CreatorProfile::query()->whereKey($creatorId)->update([
            'follower_count' => $this->query()->where('creator_id', $creatorId)->count(),
        ]);
    }
}
