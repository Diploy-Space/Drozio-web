<?php

namespace App\Http\Controllers\RestAPI\v6\Customer\Creator;

use App\Http\Requests\Customer\Creator\ApplyRequest;
use App\Http\Requests\Customer\Creator\UpdateProfileRequest;
use App\Http\Resources\V6\Customer\Creator\CreatorResource;
use App\Http\Resources\V6\Customer\Creator\ReelResource;
use App\Services\New\Creator\CreatorFollowService;
use App\Services\New\Creator\CreatorProfileService;
use App\Services\New\Creator\ReelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ProfileController extends CreatorApiController
{
    public function __construct(
        private readonly CreatorProfileService $profileService,
        private readonly CreatorFollowService $followService,
        private readonly ReelService $reelService,
    ) {}

    public function getOwn(Request $request): JsonResponse
    {
        $profile = $this->profileService->findBy(['user_id' => $request->user('api')->id]);

        if ($profile === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new CreatorResource($profile)]);
    }

    public function apply(ApplyRequest $request): JsonResponse
    {
        $result = $this->profileService->apply($request->user('api')->id, $request->validated());

        if (! $result['status']) {
            return $this->failed($result['reason'], $result['reason'] === CreatorProfileService::REASON_HANDLE_TAKEN ? translate('This handle is already taken') : translate('You already have a creator profile'), 'response.already_exist');
        }

        return $this->responseFormatter(config: config('response.default_store_200'), content: ['data' => new CreatorResource($result['profile'])]);
    }

    public function update(UpdateProfileRequest $request): JsonResponse
    {
        $profile = $this->profileService->findBy(['user_id' => $request->user('api')->id]);

        if ($profile === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(
            config: config('response.data_updated'),
            content: ['data' => new CreatorResource($this->profileService->update($profile->id, $request->validated()))],
        );
    }

    public function find(Request $request, int $creatorId): JsonResponse
    {
        $profile = $this->profileService->findApproved($creatorId);

        if ($profile === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $viewerId = $this->optionalCustomerId($request);
        $profile->setAttribute('is_following', $viewerId === null ? null : $this->followService->isFollowing($profile->id, $viewerId));
        $reels = $this->reelService->getFeed($profile->id, null, 12, 1);

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => ['creator' => new CreatorResource($profile), 'reels' => ReelResource::collection($reels)]],
        );
    }

    public function follow(Request $request, int $creatorId): JsonResponse
    {
        $profile = $this->profileService->findApproved($creatorId);

        if ($profile === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        if ((int) $profile->user_id === (int) $request->user('api')->id) {
            return $this->failed('cannot_follow_yourself', translate('You cannot follow yourself'));
        }

        $this->followService->follow($profile->id, $request->user('api')->id);

        return $this->responseFormatter(config: config('response.data_updated'), content: ['data' => ['is_following' => true, 'follower_count' => $this->profileService->find($profile->id)->follower_count]]);
    }

    public function unfollow(Request $request, int $creatorId): JsonResponse
    {
        $profile = $this->profileService->findApproved($creatorId);

        if ($profile === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        $this->followService->unfollow($profile->id, $request->user('api')->id);

        return $this->responseFormatter(config: config('response.data_updated'), content: ['data' => ['is_following' => false, 'follower_count' => $this->profileService->find($profile->id)->follower_count]]);
    }
}
