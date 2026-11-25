<?php

namespace App\Services\New\Creator;

use App\Enums\BusinessModule;
use App\Models\CreatorProfile;
use App\Models\Product;
use App\Models\Reel;
use App\Models\ReelProduct;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Str;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ReelService extends BaseService
{
    public const PRIVATE_DISK = 'local';

    public const PUBLIC_DIRECTORY = 'reels/';

    public const REASON_NOT_FOUND = 'reel_not_found';

    public const REASON_PRODUCT_UNAVAILABLE = 'product_unavailable';

    public const REASON_TAG_LIMIT = 'tag_limit_reached';

    public const REASON_ALREADY_TAGGED = 'product_already_tagged';

    public const REASON_TAG_NOT_FOUND = 'tag_not_found';

    public function __construct(
        Reel $reel,
        private readonly CreatorSettingsService $settings,
        private readonly CreatorProfileService $profileService,
    ) {
        parent::__construct($reel);
    }

    public function getFeed(?int $creatorId, ?int $productId, int $dataLimit, ?int $page): LengthAwarePaginator
    {
        return $this->query()
            ->with(['creator', 'tags.product'])
            ->where('status', Reel::STATUS_APPROVED)
            ->whereHas('creator', fn (Builder $creator) => $creator->where('status', CreatorProfile::STATUS_APPROVED))
            ->when($creatorId !== null, fn (Builder $builder) => $builder->where('creator_id', $creatorId))
            ->when($productId !== null, fn (Builder $builder) => $builder->whereHas('tags', fn (Builder $tags) => $tags->where('product_id', $productId)))
            ->orderByDesc('published_at')
            ->orderByDesc('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function getListForCreator(int $creatorId, int $dataLimit, ?int $page): LengthAwarePaginator
    {
        return $this->query()
            ->with(['creator', 'tags.product'])
            ->where('creator_id', $creatorId)
            ->where('status', '!=', Reel::STATUS_REMOVED)
            ->latest('id')
            ->paginate(perPage: $dataLimit, page: $page);
    }

    public function getList(?string $searchValue = null, int $dataLimit = 25, ?int $page = null, array $filters = []): LengthAwarePaginator
    {
        $query = $this->query()
            ->with('creator')
            ->when($searchValue, fn (Builder $builder) => $builder->where(fn (Builder $inner) => $inner->where('caption', 'like', "%{$searchValue}%")->orWhereHas('creator', fn (Builder $creator) => $creator->where('handle', 'like', "%{$searchValue}%"))))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $query->paginate(perPage: $dataLimit, page: $page)->appends($this->listQueryString($searchValue, null, $filters));
    }

    public function getStatsForCreator(int $creatorId): array
    {
        $byStatus = $this->query()->where('creator_id', $creatorId)->selectRaw('status, count(*) as total')->groupBy('status')->pluck('total', 'status');
        $totals = $this->query()->where('creator_id', $creatorId)->where('status', Reel::STATUS_APPROVED)
            ->selectRaw('coalesce(sum(view_count),0) as views, coalesce(sum(like_count),0) as likes, coalesce(sum(share_count),0) as shares, coalesce(sum(comment_count),0) as comments, coalesce(sum(click_count),0) as clicks')
            ->first();

        return [
            'reels_by_status' => [
                'pending' => (int) ($byStatus['pending'] ?? 0),
                'approved' => (int) ($byStatus['approved'] ?? 0),
                'rejected' => (int) ($byStatus['rejected'] ?? 0),
            ],
            'totals' => [
                'views' => (int) $totals->views,
                'likes' => (int) $totals->likes,
                'shares' => (int) $totals->shares,
                'comments' => (int) $totals->comments,
                'product_clicks' => (int) $totals->clicks,
            ],
            'top_reels' => $this->query()->where('creator_id', $creatorId)->where('status', Reel::STATUS_APPROVED)->orderByDesc('click_count')->orderByDesc('view_count')->limit(5)->get(['id', 'caption', 'view_count', 'click_count'])->map(fn ($reel) => ['id' => $reel->id, 'caption' => $reel->caption, 'views' => $reel->view_count, 'product_clicks' => $reel->click_count])->all(),
        ];
    }

    public function find(mixed $id, array $relations = ['creator', 'tags.product']): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function findPublic(int $id, array $relations = ['creator', 'tags.product']): ?Model
    {
        return $this->query()->with($relations)->where('id', $id)->where('status', Reel::STATUS_APPROVED)->first();
    }

    public function findForCreator(int $id, int $creatorId, array $relations = ['creator', 'tags.product']): ?Model
    {
        return $this->query()->with($relations)->where('id', $id)->where('creator_id', $creatorId)->where('status', '!=', Reel::STATUS_REMOVED)->first();
    }

    public function create(CreatorProfile $creator, UploadedFile $video, ?UploadedFile $thumbnail, array $data): array
    {
        $productIds = array_values(array_unique(array_map('intval', $data['product_ids'] ?? [])));

        if (count($productIds) > (int) $this->settings->value('max_tags_per_reel')) {
            return ['status' => false, 'reason' => self::REASON_TAG_LIMIT];
        }

        if ($productIds !== [] && $this->activeProducts($productIds)->count() !== count($productIds)) {
            return ['status' => false, 'reason' => self::REASON_PRODUCT_UNAVAILABLE];
        }

        $directory = 'creator-reels/'.$creator->id.'/';
        $videoPath = $directory.Str::uuid().'.'.($video->guessExtension() ?: 'mp4');
        Storage::disk(self::PRIVATE_DISK)->put($videoPath, $video->get());

        $thumbnailPath = null;

        if ($thumbnail !== null) {
            $thumbnailPath = $directory.Str::uuid().'.'.($thumbnail->guessExtension() ?: 'jpg');
            Storage::disk(self::PRIVATE_DISK)->put($thumbnailPath, $thumbnail->get());
        }

        $reel = DB::transaction(function () use ($creator, $video, $data, $videoPath, $thumbnailPath, $productIds): Model {
            $reel = $this->query()->create([
                'creator_id' => $creator->id,
                'caption' => $data['caption'] ?? null,
                'status' => Reel::STATUS_PENDING,
                'private_video_path' => $videoPath,
                'private_thumbnail_path' => $thumbnailPath,
                'video_mime' => $video->getMimeType(),
                'video_size_bytes' => $video->getSize(),
                'duration_seconds' => (int) $data['duration_seconds'],
            ]);

            foreach ($productIds as $productId) {
                ReelProduct::query()->create(['reel_id' => $reel->id, 'product_id' => $productId]);
            }

            return $reel;
        });

        if ((bool) $this->settings->value('auto_approve_reels')) {
            $reel = $this->approve($reel->id, null) ?? $reel;
        }

        return ['status' => true, 'reel' => $reel->load(['creator', 'tags.product'])];
    }

    public function addTag(int $reelId, int $creatorId, int $productId): array
    {
        $reel = $this->findForCreator($reelId, $creatorId, []);

        if ($reel === null) {
            return ['status' => false, 'reason' => self::REASON_NOT_FOUND];
        }

        if ($this->activeProducts([$productId])->isEmpty()) {
            return ['status' => false, 'reason' => self::REASON_PRODUCT_UNAVAILABLE];
        }

        if (ReelProduct::query()->where('reel_id', $reelId)->count() >= (int) $this->settings->value('max_tags_per_reel')) {
            return ['status' => false, 'reason' => self::REASON_TAG_LIMIT];
        }

        try {
            $tag = ReelProduct::query()->create(['reel_id' => $reelId, 'product_id' => $productId]);
        } catch (UniqueConstraintViolationException) {
            return ['status' => false, 'reason' => self::REASON_ALREADY_TAGGED];
        }

        return ['status' => true, 'tag' => $tag->load('product')];
    }

    public function removeTag(int $reelId, int $creatorId, int $tagId): array
    {
        if ($this->findForCreator($reelId, $creatorId, []) === null) {
            return ['status' => false, 'reason' => self::REASON_NOT_FOUND];
        }

        $deleted = ReelProduct::query()->where('reel_id', $reelId)->where('id', $tagId)->delete();

        return $deleted === 0 ? ['status' => false, 'reason' => self::REASON_TAG_NOT_FOUND] : ['status' => true];
    }

    public function findTaggedProduct(int $reelId, int $productId): ?Model
    {
        return ReelProduct::query()->where('reel_id', $reelId)->where('product_id', $productId)->first();
    }

    public function approve(int $id, ?int $adminId): ?Model
    {
        $reel = $this->query()->find($id);

        if ($reel === null || $reel->status === Reel::STATUS_REMOVED) {
            return null;
        }

        $videoPath = $this->publish($reel->private_video_path);

        if ($videoPath === null) {
            return null;
        }

        $reel->update([
            'status' => Reel::STATUS_APPROVED,
            'public_video_path' => $videoPath,
            'public_thumbnail_path' => $reel->private_thumbnail_path === null ? null : $this->publish($reel->private_thumbnail_path),
            'rejection_reason' => null,
            'reviewed_by' => $adminId,
            'reviewed_at' => now(),
            'published_at' => $reel->published_at ?? now(),
        ]);

        $this->profileService->recountReels($reel->creator_id);

        return $reel->refresh();
    }

    public function reject(int $id, string $reason, int $adminId): ?Model
    {
        return $this->withdraw($id, Reel::STATUS_REJECTED, $reason, $adminId);
    }

    public function remove(int $id, ?string $reason, ?int $adminId): ?Model
    {
        return $this->withdraw($id, Reel::STATUS_REMOVED, $reason, $adminId);
    }

    public function streamPrivate(Reel $reel, string $asset): ?StreamedResponse
    {
        $path = $asset === 'thumbnail' ? $reel->private_thumbnail_path : $reel->private_video_path;
        $disk = Storage::disk(self::PRIVATE_DISK);

        if ($path === null || ! $disk->exists($path)) {
            return null;
        }

        return $disk->response($path, basename($path), [
            'Content-Type' => $asset === 'thumbnail' ? 'image/'.pathinfo($path, PATHINFO_EXTENSION) : $reel->video_mime,
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    public function publicUrl(?string $path): ?string
    {
        return $path === null ? null : Storage::disk($this->storageDisk())->url($path);
    }

    private function withdraw(int $id, string $status, ?string $reason, ?int $adminId): ?Model
    {
        $reel = $this->query()->find($id);

        if ($reel === null) {
            return null;
        }

        foreach (array_filter([$reel->public_video_path, $reel->public_thumbnail_path]) as $path) {
            Storage::disk($this->storageDisk())->delete($path);
        }

        $reel->update([
            'status' => $status,
            'public_video_path' => null,
            'public_thumbnail_path' => null,
            'rejection_reason' => $reason !== null ? mb_substr($reason, 0, 255) : null,
            'reviewed_by' => $adminId,
            'reviewed_at' => now(),
        ]);

        $this->profileService->recountReels($reel->creator_id);

        return $reel->refresh();
    }

    private function publish(string $privatePath): ?string
    {
        $private = Storage::disk(self::PRIVATE_DISK);

        if (! $private->exists($privatePath)) {
            return null;
        }

        $publicPath = self::PUBLIC_DIRECTORY.Str::uuid().'.'.pathinfo($privatePath, PATHINFO_EXTENSION);
        Storage::disk($this->storageDisk())->put($publicPath, $private->get($privatePath));

        return $publicPath;
    }

    private function activeProducts(array $productIds)
    {
        return Product::query()->whereIn('id', $productIds)->active()->businessModule(BusinessModule::RETAIL)->get(['id']);
    }
}
