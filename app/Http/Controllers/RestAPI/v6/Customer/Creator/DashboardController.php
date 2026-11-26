<?php

namespace App\Http\Controllers\RestAPI\v6\Customer\Creator;

use App\Http\Requests\Customer\Creator\PayoutRequest;
use App\Http\Resources\V6\Customer\Creator\CreatorResource;
use App\Services\New\Creator\AffiliateSettingService;
use App\Services\New\Creator\CommissionService;
use App\Services\New\Creator\CreatorLedgerService;
use App\Services\New\Creator\CreatorProfileService;
use App\Services\New\Creator\CreatorSettingsService;
use App\Services\New\Creator\PayoutService;
use App\Services\New\Creator\ReelService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends CreatorApiController
{
    public function __construct(
        private readonly CreatorProfileService $profileService,
        private readonly CreatorLedgerService $ledgerService,
        private readonly CommissionService $commissionService,
        private readonly PayoutService $payoutService,
        private readonly ReelService $reelService,
        private readonly CreatorSettingsService $settings,
        private readonly AffiliateSettingService $affiliateSettingService,
    ) {}

    public function getDashboard(Request $request): JsonResponse
    {
        $profile = $this->profileService->findBy(['user_id' => $request->user('api')->id]);

        if ($profile === null) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => [
            'creator' => new CreatorResource($profile),
            'balance' => $this->ledgerService->getBalance($profile->id),
            'commission_this_month' => $this->commissionService->getMonthTotal($profile->id),
            'hold_days' => (int) $this->settings->value('hold_days'),
            'minimum_payout' => number_format((float) $this->settings->value('min_payout_amount'), 2, '.', ''),
            ...$this->reelService->getStatsForCreator($profile->id),
        ]]);
    }

    public function getCommissions(Request $request): JsonResponse
    {
        $profile = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($profile instanceof JsonResponse) {
            return $profile;
        }

        $args = $this->listArgs($request, maxLimit: 50);
        $status = in_array($request->query('status'), ['accrued', 'reversed'], true) ? $request->query('status') : null;
        $commissions = $this->commissionService->getListForCreator($profile->id, $status, $args['limit'], $args['offset']);

        return $this->responseFormatter(config: config('response.data_fetched'), content: [
            'data' => $commissions->getCollection()->map(fn ($commission) => [
                'id' => $commission->id,
                'order_id' => $commission->order_id,
                'product' => ['id' => $commission->product_id, 'name' => $commission->product?->name],
                'base_amount' => $commission->base_amount,
                'rate_percent' => $commission->rate_percent,
                'amount' => $commission->amount,
                'status' => $commission->status,
                'delivered_at' => $commission->delivered_at,
                'available_at' => $commission->available_at,
                'is_available' => $commission->status === 'accrued' && $commission->available_at->isPast(),
                'reversal_reason' => $commission->reversal_reason,
            ])->values(),
            'pagination' => $this->paginateFormatter($commissions),
        ]);
    }

    public function getPayouts(Request $request): JsonResponse
    {
        $profile = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($profile instanceof JsonResponse) {
            return $profile;
        }

        $args = $this->listArgs($request, maxLimit: 50);
        $payouts = $this->payoutService->getListForCreator($profile->id, $args['limit'], $args['offset']);

        return $this->responseFormatter(config: config('response.data_fetched'), content: [
            'data' => $payouts->getCollection()->map(fn ($payout) => $this->payoutPayload($payout))->values(),
            'pagination' => $this->paginateFormatter($payouts),
        ]);
    }

    public function requestPayout(PayoutRequest $request): JsonResponse
    {
        $profile = $this->approvedCreatorOrFail($request, $this->profileService);

        if ($profile instanceof JsonResponse) {
            return $profile;
        }

        $result = $this->payoutService->request($profile, (float) $request->input('amount'), $request->input('method'), (array) $request->input('details', []));

        if (! $result['status']) {
            return $this->failed($result['reason'], match ($result['reason']) {
                PayoutService::REASON_BELOW_MINIMUM => translate('The amount is below the minimum payout'),
                PayoutService::REASON_INSUFFICIENT_BALANCE => translate('You do not have enough available balance'),
                PayoutService::REASON_WALLET_DISABLED => translate('Wallet payouts are not available right now'),
                default => translate('Something went wrong'),
            });
        }

        return $this->responseFormatter(config: config('response.default_store_200'), content: ['data' => $this->payoutPayload($result['payout'])]);
    }

    public function getAffiliateSettings(int $productId): JsonResponse
    {
        $setting = $this->affiliateSettingService->findForProduct($productId);
        $campaign = $this->affiliateSettingService->activeCampaign();
        $enabled = $setting !== null && $setting->is_enabled && (float) $setting->rate_percent > 0;

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => [
            'product_id' => $productId,
            'is_enabled' => $enabled,
            'rate_percent' => $enabled ? $this->affiliateSettingService->effectiveRate($setting, $campaign) : 0.0,
            'campaign' => $enabled && $campaign !== null ? ['name' => $campaign->name, 'bonus_rate_percent' => $campaign->bonus_rate_percent, 'ends_at' => $campaign->ends_at] : null,
            'attribution_window_days' => (int) $this->settings->value('attribution_window_days'),
        ]]);
    }

    private function payoutPayload($payout): array
    {
        $account = $payout->details['account_number'] ?? null;

        return [
            'id' => $payout->id,
            'amount' => $payout->amount,
            'method' => $payout->method,
            'status' => $payout->status,
            'account' => $account === null ? null : '****'.substr((string) $account, -4),
            'reference' => $payout->reference,
            'rejection_reason' => $payout->rejection_reason,
            'requested_at' => $payout->created_at,
            'paid_at' => $payout->paid_at,
        ];
    }
}
