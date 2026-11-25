<?php

namespace App\Services\New\Creator;

use App\Models\CreatorProfile;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;

class CreatorProfileService extends BaseService
{
    public const REASON_ALREADY_APPLIED = 'creator_profile_exists';

    public const REASON_HANDLE_TAKEN = 'handle_taken';

    public function __construct(CreatorProfile $creatorProfile, private readonly CreatorSettingsService $settings)
    {
        parent::__construct($creatorProfile);
    }

    public function getList(?string $searchValue = null, int $dataLimit = 25, ?int $page = null, array $filters = []): LengthAwarePaginator
    {
        $query = $this->query()
            ->with('user')
            ->when($searchValue, fn (Builder $builder) => $builder->where(fn (Builder $inner) => $inner->where('handle', 'like', "%{$searchValue}%")->orWhere('display_name', 'like', "%{$searchValue}%")))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $query->paginate(perPage: $dataLimit, page: $page)->appends($this->listQueryString($searchValue, null, $filters));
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

    public function findApproved(int $id): ?Model
    {
        return $this->findBy(['id' => $id, 'status' => CreatorProfile::STATUS_APPROVED]);
    }

    public function apply(int $userId, array $data): array
    {
        if ($this->findBy(['user_id' => $userId]) !== null) {
            return ['status' => false, 'reason' => self::REASON_ALREADY_APPLIED];
        }

        if ($this->findBy(['handle' => strtolower($data['handle'])]) !== null) {
            return ['status' => false, 'reason' => self::REASON_HANDLE_TAKEN];
        }

        $approved = (bool) $this->settings->value('auto_approve_creators');

        return ['status' => true, 'profile' => $this->query()->create([
            'user_id' => $userId,
            'handle' => strtolower($data['handle']),
            'display_name' => $data['display_name'],
            'bio' => $data['bio'] ?? null,
            'status' => $approved ? CreatorProfile::STATUS_APPROVED : CreatorProfile::STATUS_PENDING,
            'approved_at' => $approved ? now() : null,
        ])];
    }

    public function update(mixed $id, array $data): ?Model
    {
        $profile = $this->query()->find($id);

        if ($profile === null) {
            return null;
        }

        $profile->update(array_filter([
            'display_name' => $data['display_name'] ?? null,
            'bio' => array_key_exists('bio', $data) ? $data['bio'] : null,
        ], static fn ($value) => $value !== null));

        return $profile->refresh();
    }

    public function review(int $id, string $action, ?string $reason, int $adminId): ?Model
    {
        $status = match ($action) {
            'approve' => CreatorProfile::STATUS_APPROVED,
            'reject' => CreatorProfile::STATUS_REJECTED,
            'suspend' => CreatorProfile::STATUS_SUSPENDED,
            default => null,
        };

        $profile = $status === null ? null : $this->query()->find($id);

        if ($profile === null) {
            return null;
        }

        $profile->update([
            'status' => $status,
            'rejection_reason' => $status === CreatorProfile::STATUS_APPROVED ? null : $reason,
            'reviewed_by' => $adminId,
            'approved_at' => $status === CreatorProfile::STATUS_APPROVED ? ($profile->approved_at ?? now()) : $profile->approved_at,
        ]);

        return $profile->refresh();
    }

    public function recountReels(int $creatorId): int
    {
        return DB::table('drojio_creator_profiles')->where('id', $creatorId)->update([
            'reel_count' => DB::table('drojio_reels')->where('creator_id', $creatorId)->where('status', 'approved')->count(),
        ]);
    }
}
