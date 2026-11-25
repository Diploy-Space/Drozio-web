<?php

namespace App\Http\Controllers\RestAPI\v6\Customer\Creator;

use App\Http\Requests\Customer\Creator\EventRequest;
use App\Http\Requests\Customer\Creator\ReelUploadRequest;
use App\Http\Requests\Customer\Creator\TagRequest;
use App\Http\Resources\V6\Customer\Creator\ReelResource;
use App\Models\ReelLike;
use App\Services\New\Creator\CreatorProfileService;
use App\Services\New\Creator\ReelEventService;
use App\Services\New\Creator\ReelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ReelController extends CreatorApiController
{
    public function __construct(
        private readonly ReelService $reelService,
        private readonly ReelEventService $eventService,
        private readonly CreatorProfileService $profileService,
    ) {}

    public function getFeed(Request $request): JsonResponse
    {
        $args = $this->listArgs($request, defaultLimit: 10, maxLimit: 30);
        $reels = $this->reelService->getFeed(
            $request->filled('creator_id') ? $request->integer('creator_id') : null,
            $request->filled('product_id') ? $request->integer('product_id') : null,
            $args['limit'],
            $args['offset'],
        );

        $viewerId = $this->optionalCustomerId($request);
        $liked = $viewerId === null ? collect() : ReelLike::query()->where('user_id', $viewerId)->whereIn('reel_id', $reels->pluck('id'))->pluck('reel_id');
        $reels->getCollection()->each(fn ($reel) => $reel->setAttribute('liked', $viewerId === null ? null : $liked->contains($reel->id)));

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => ReelResource::collection($reels), 'pagination' => $this->paginateFormatter($reels)],
        );
    }

    public function getOwn(Request $request): JsonResponse
    {
        $creator = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($creator instanceof JsonResponse) {
            return $creator;
        }

        $args = $this->listArgs($request, maxLimit: 30);
        $reels = $this->reelService->getListForCreator($creator->id, $args['limit'], $args['offset']);

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => ReelResource::collection($reels), 'pagination' => $this->paginateFormatter($reels)],
        );
    }

    public function upload(ReelUploadRequest $request): JsonResponse
    {
        $creator = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($creator instanceof JsonResponse) {
            return $creator;
        }

        $result = $this->reelService->create($creator, $request->file('video'), $request->file('thumbnail'), $request->validated());

        if (! $result['status']) {
            return $this->failed($result['reason'], $this->message($result['reason']));
        }

        return $this->responseFormatter(config: config('response.default_store_200'), content: ['data' => new ReelResource($result['reel'])]);
    }

    public function delete(Request $request, int $reelId): JsonResponse
    {
        $creator = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($creator instanceof JsonResponse) {
            return $creator;
        }

        if ($this->reelService->findForCreator($reelId, $creator->id, []) === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $this->reelService->remove($reelId, null, null);

        return $this->responseFormatter(config: config('response.deleted'));
    }

    public function addTag(TagRequest $request, int $reelId): JsonResponse
    {
        $creator = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($creator instanceof JsonResponse) {
            return $creator;
        }

        $result = $this->reelService->addTag($reelId, $creator->id, $request->integer('product_id'));

        if (! $result['status']) {
            return $this->failed($result['reason'], $this->message($result['reason']), $result['reason'] === ReelService::REASON_NOT_FOUND ? 'response.not_found_404' : 'response.unprocessable_entity_422');
        }

        return $this->responseFormatter(config: config('response.default_store_200'), content: ['data' => [
            'tag_id' => $result['tag']->id,
            'product_id' => $result['tag']->product_id,
            'name' => $result['tag']->product?->name,
        ]]);
    }

    public function removeTag(Request $request, int $reelId, int $tagId): JsonResponse
    {
        $creator = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($creator instanceof JsonResponse) {
            return $creator;
        }

        $result = $this->reelService->removeTag($reelId, $creator->id, $tagId);

        return $result['status']
            ? $this->responseFormatter(config: config('response.deleted'))
            : $this->responseFormatter(config: config('response.not_found_404'));
    }

    public function recordEvent(EventRequest $request, int $reelId): JsonResponse
    {
        $reel = $this->reelService->findPublic($reelId);

        if ($reel === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $userId = $this->optionalCustomerId($request);
        $actorKey = $userId !== null ? 'u:'.$userId : 'g:'.sha1((string) $request->ip());

        $result = $this->eventService->record(
            $reel,
            $request->input('type'),
            $userId,
            $actorKey,
            $request->filled('product_id') ? $request->integer('product_id') : null,
            $request->input('comment'),
        );

        if (! $result['status']) {
            return $result['reason'] === ReelEventService::REASON_LOGIN_REQUIRED
                ? $this->responseFormatter(config: config('response.unauthorized_401'), errors: [['error_code' => $result['reason'], 'message' => translate('Please sign in to do this')]])
                : $this->failed($result['reason'], $this->message($result['reason']));
        }

        return $this->responseFormatter(config: config('response.data_updated'), content: ['data' => $result + ['counts' => $this->reelService->find($reelId, [])->only(['view_count', 'like_count', 'share_count', 'comment_count', 'click_count'])]]);
    }

    private function message(string $reason): string
    {
        return match ($reason) {
            ReelService::REASON_NOT_FOUND => translate('Reel not found'),
            ReelService::REASON_PRODUCT_UNAVAILABLE => translate('One of the products is not available'),
            ReelService::REASON_TAG_LIMIT => translate('You have tagged too many products'),
            ReelService::REASON_ALREADY_TAGGED => translate('This product is already tagged'),
            ReelService::REASON_TAG_NOT_FOUND => translate('Tag not found'),
            ReelEventService::REASON_PRODUCT_NOT_TAGGED => translate('This product is not tagged on the reel'),
            ReelEventService::REASON_COMMENT_REQUIRED => translate('Comment text is required'),
            default => translate('Something went wrong'),
        };
    }
}
