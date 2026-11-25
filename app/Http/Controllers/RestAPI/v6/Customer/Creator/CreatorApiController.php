<?php

namespace App\Http\Controllers\RestAPI\v6\Customer\Creator;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Models\CreatorProfile;
use App\Services\New\Creator\CreatorProfileService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

abstract class CreatorApiController extends BaseApiController
{
    protected function optionalCustomerId(Request $request): ?int
    {
        $token = (string) preg_replace('/^Bearer\s+/i', '', (string) $request->header('authorization'));

        if ($token === '' || ! str_contains($token, '.')) {
            return null;
        }

        return auth('api')->user()?->id;
    }

    protected function approvedCreatorOrFail(Request $request, CreatorProfileService $profileService): CreatorProfile|JsonResponse
    {
        $profile = $profileService->findBy(['user_id' => $request->user('api')->id]);

        if ($profile === null || ! $profile->isApproved()) {
            return $this->responseFormatter(
                config: config('response.forbidden_403'),
                errors: [['error_code' => 'creator_not_approved', 'message' => translate('You need an approved creator profile to do this')]],
            );
        }

        return $profile;
    }

    protected function failed(string $reason, string $message, string $configKey = 'response.unprocessable_entity_422'): JsonResponse
    {
        return $this->responseFormatter(config: config($configKey), errors: [['error_code' => $reason, 'message' => $message]]);
    }
}
