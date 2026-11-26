<?php

namespace App\Http\Controllers\RestAPI\v6\Vendor;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Vendor\Affiliate\SaveRequest;
use App\Services\New\Creator\AffiliateSettingService;
use App\Services\New\Platform\AuditLogService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AffiliateSettingController extends BaseApiController
{
    public function __construct(
        private readonly AffiliateSettingService $affiliateSettingService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function get(Request $request, int $productId): JsonResponse
    {
        $sellerId = (int) $request->attributes->get('seller')->id;
        $setting = $this->affiliateSettingService->findForSeller($productId, $sellerId);

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => [
            'product_id' => $productId,
            'is_enabled' => (bool) $setting?->is_enabled,
            'rate_percent' => (float) ($setting?->rate_percent ?? 0),
            'max_rate_percent' => $this->affiliateSettingService->maxRate(),
        ]]);
    }

    public function save(SaveRequest $request, int $productId): JsonResponse
    {
        $seller = $request->attributes->get('seller');
        $result = $this->affiliateSettingService->save((int) $seller->id, $productId, $request->boolean('is_enabled'), (float) $request->input('rate_percent'));

        if (! $result['status']) {
            return $this->responseFormatter(
                config: config($result['reason'] === AffiliateSettingService::REASON_PRODUCT_NOT_FOUND ? 'response.not_found_404' : 'response.unprocessable_entity_422'),
                content: isset($result['max_rate']) ? ['max_rate_percent' => $result['max_rate']] : null,
                errors: [['error_code' => $result['reason'], 'message' => $result['reason'] === AffiliateSettingService::REASON_RATE_ABOVE_LIMIT ? translate('The commission rate is above the platform limit') : translate('Product not found')]],
            );
        }

        $this->auditLogService->record(
            action: 'affiliate_setting.saved',
            actorType: AuditLogService::ACTOR_VENDOR,
            actorId: (int) $seller->id,
            subject: $result['setting'],
            newValues: ['is_enabled' => $request->boolean('is_enabled'), 'rate_percent' => (float) $request->input('rate_percent')],
            ipAddress: $request->ip(),
            userAgent: $request->userAgent(),
        );

        return $this->responseFormatter(config: config('response.data_updated'), content: ['data' => [
            'product_id' => $productId,
            'is_enabled' => $result['setting']->is_enabled,
            'rate_percent' => $result['setting']->rate_percent,
            'max_rate_percent' => $this->affiliateSettingService->maxRate(),
        ]]);
    }
}
