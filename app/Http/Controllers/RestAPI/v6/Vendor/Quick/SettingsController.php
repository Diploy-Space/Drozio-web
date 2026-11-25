<?php

namespace App\Http\Controllers\RestAPI\v6\Vendor\Quick;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Vendor\Quick\SettingsRequest;
use App\Http\Resources\V6\Vendor\Quick\SettingsResource;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\QuickStoreService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SettingsController extends BaseApiController
{
    public function __construct(
        private readonly QuickStoreService $quickStoreService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function getSettings(Request $request): JsonResponse
    {
        $store = $this->quickStoreService->findBy(['shop_id' => $request->attributes->get('seller')->shop?->id]);

        if ($store === null) {
            return $this->notEnrolled();
        }

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => new SettingsResource($store)],
        );
    }

    public function updateSettings(SettingsRequest $request): JsonResponse
    {
        $seller = $request->attributes->get('seller');
        $store = $this->quickStoreService->findBy(['shop_id' => $seller->shop?->id]);

        if ($store === null) {
            return $this->notEnrolled();
        }

        $data = $request->validated();

        foreach (['opens_at', 'closes_at'] as $time) {
            if (isset($data[$time])) {
                $data[$time] .= ':00';
            }
        }

        $updated = $this->quickStoreService->update($store->id, $data);

        $this->auditLogService->record(
            action: 'quick_store.vendor_settings_updated',
            actorType: AuditLogService::ACTOR_VENDOR,
            actorId: (int) $seller->id,
            subject: $updated,
            oldValues: $store->only(array_keys($request->validated())),
            newValues: $updated->only(array_keys($request->validated())),
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return $this->responseFormatter(
            config: config('response.data_updated'),
            content: ['data' => new SettingsResource($updated->load(['shop', 'serviceZone']))],
        );
    }

    private function notEnrolled(): JsonResponse
    {
        return $this->responseFormatter(
            config: config('response.not_found_404'),
            errors: [['error_code' => 'quick_store_not_enrolled', 'message' => translate('Your shop is not enrolled in quick delivery')]],
        );
    }
}
