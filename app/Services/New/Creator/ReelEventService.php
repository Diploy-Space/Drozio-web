<?php

namespace App\Services\New\Creator;

use App\Models\Reel;
use App\Models\ReelComment;
use App\Models\ReelEvent;
use App\Models\ReelLike;
use App\Services\BaseService;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\DB;

class ReelEventService extends BaseService
{
    public const REASON_LOGIN_REQUIRED = 'login_required';

    public const REASON_PRODUCT_NOT_TAGGED = 'product_not_tagged';

    public const REASON_COMMENT_REQUIRED = 'comment_text_required';

    public function __construct(
        ReelEvent $reelEvent,
        private readonly ReelService $reelService,
        private readonly AttributionService $attributionService,
    ) {
        parent::__construct($reelEvent);
    }

    public function record(Reel $reel, string $type, ?int $userId, string $actorKey, ?int $productId = null, ?string $comment = null): array
    {
        return match ($type) {
            ReelEvent::TYPE_VIEW => $this->view($reel, $userId, $actorKey),
            ReelEvent::TYPE_SHARE => $this->simple($reel, $type, $userId, $actorKey, 'share_count'),
            ReelEvent::TYPE_LIKE => $this->like($reel, $userId, $actorKey),
            ReelEvent::TYPE_UNLIKE => $this->unlike($reel, $userId, $actorKey),
            ReelEvent::TYPE_COMMENT => $this->comment($reel, $userId, $actorKey, $comment),
            ReelEvent::TYPE_PRODUCT_CLICK => $this->productClick($reel, $userId, $actorKey, $productId),
            default => ['status' => false, 'reason' => 'event_not_supported'],
        };
    }

    private function view(Reel $reel, ?int $userId, string $actorKey): array
    {
        try {
            $this->log($reel->id, ReelEvent::TYPE_VIEW, $userId, $actorKey, null, sha1('view|'.$reel->id.'|'.$actorKey.'|'.now()->format('YmdH')));
        } catch (UniqueConstraintViolationException) {
            return ['status' => true, 'counted' => false];
        }

        $reel->increment('view_count');

        return ['status' => true, 'counted' => true];
    }

    private function simple(Reel $reel, string $type, ?int $userId, string $actorKey, string $counter): array
    {
        $this->log($reel->id, $type, $userId, $actorKey);
        $reel->increment($counter);

        return ['status' => true, 'counted' => true];
    }

    private function like(Reel $reel, ?int $userId, string $actorKey): array
    {
        if ($userId === null) {
            return ['status' => false, 'reason' => self::REASON_LOGIN_REQUIRED];
        }

        return DB::transaction(function () use ($reel, $userId, $actorKey): array {
            try {
                ReelLike::query()->create(['reel_id' => $reel->id, 'user_id' => $userId]);
            } catch (UniqueConstraintViolationException) {
                return ['status' => true, 'counted' => false];
            }

            $this->log($reel->id, ReelEvent::TYPE_LIKE, $userId, $actorKey);
            $reel->increment('like_count');

            return ['status' => true, 'counted' => true];
        });
    }

    private function unlike(Reel $reel, ?int $userId, string $actorKey): array
    {
        if ($userId === null) {
            return ['status' => false, 'reason' => self::REASON_LOGIN_REQUIRED];
        }

        return DB::transaction(function () use ($reel, $userId, $actorKey): array {
            if (ReelLike::query()->where('reel_id', $reel->id)->where('user_id', $userId)->delete() === 0) {
                return ['status' => true, 'counted' => false];
            }

            $this->log($reel->id, ReelEvent::TYPE_UNLIKE, $userId, $actorKey);
            Reel::query()->whereKey($reel->id)->where('like_count', '>', 0)->decrement('like_count');

            return ['status' => true, 'counted' => true];
        });
    }

    private function comment(Reel $reel, ?int $userId, string $actorKey, ?string $comment): array
    {
        if ($userId === null) {
            return ['status' => false, 'reason' => self::REASON_LOGIN_REQUIRED];
        }

        if (blank($comment)) {
            return ['status' => false, 'reason' => self::REASON_COMMENT_REQUIRED];
        }

        return DB::transaction(function () use ($reel, $userId, $actorKey, $comment): array {
            ReelComment::query()->create(['reel_id' => $reel->id, 'user_id' => $userId, 'body' => mb_substr(trim($comment), 0, 300)]);
            $this->log($reel->id, ReelEvent::TYPE_COMMENT, $userId, $actorKey);
            $reel->increment('comment_count');

            return ['status' => true, 'counted' => true];
        });
    }

    private function productClick(Reel $reel, ?int $userId, string $actorKey, ?int $productId): array
    {
        if ($productId === null || $this->reelService->findTaggedProduct($reel->id, $productId) === null) {
            return ['status' => false, 'reason' => self::REASON_PRODUCT_NOT_TAGGED];
        }

        $this->log($reel->id, ReelEvent::TYPE_PRODUCT_CLICK, $userId, $actorKey, $productId);
        $reel->increment('click_count');

        $attribution = $userId === null ? null : $this->attributionService->recordClick($reel, $productId, $userId);

        return ['status' => true, 'counted' => true, 'attributed' => $attribution !== null];
    }

    private function log(int $reelId, string $type, ?int $userId, string $actorKey, ?int $productId = null, ?string $dedupeKey = null): void
    {
        $this->query()->create([
            'reel_id' => $reelId,
            'user_id' => $userId,
            'actor_key' => $actorKey,
            'event_type' => $type,
            'product_id' => $productId,
            'dedupe_key' => $dedupeKey,
        ]);
    }
}
