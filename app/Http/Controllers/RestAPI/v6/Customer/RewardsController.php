<?php

namespace App\Http\Controllers\RestAPI\v6\Customer;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use App\Http\Requests\Customer\Rewards\LedgerRequest;
use App\Http\Resources\V6\Customer\LoyaltyPointResource;
use App\Services\New\CustomerService;
use App\Services\New\LoyaltyPointService;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class RewardsController extends BaseApiController
{
    public function __construct(
        private readonly LoyaltyPointService $loyaltyPointService,
        private readonly CustomerService $customerService,
    ) {}

    public function getBalance(Request $request): JsonResponse
    {
        $customer = $this->customerService->find(id: $request->user('api')->id);
        $active = $this->isActive();

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: ['data' => [
                'rewards_active' => $active,
                'loyalty_points' => $active ? (int) $customer->loyalty_point : 0,
                'minimum_convertible_points' => $active ? $this->loyaltyPointService->getMinimumConvertiblePoint() : null,
                'point_exchange_rate' => $active ? (float) getWebConfig(name: 'loyalty_point_exchange_rate') : null,
                'wallet_balance' => (int) getWebConfig(name: 'wallet_status') === 1 ? (float) $customer->wallet_balance : null,
            ]],
        );
    }

    public function getLedger(LedgerRequest $request): JsonResponse
    {
        if (! $this->isActive()) {
            return $this->responseFormatter(config: config('response.loyalty_point_inactive'));
        }

        $customerId = $request->user('api')->id;
        $range = $request->filled('start_date') || $request->filled('end_date')
            ? [
                Carbon::parse($request->input('start_date', '1970-01-01'))->startOfDay(),
                Carbon::parse($request->input('end_date', now()))->endOfDay(),
            ]
            : null;

        $entries = $this->loyaltyPointService->getList(
            dataLimit: (int) $request->input('limit', DEFAULT_DATA_LIMIT),
            page: (int) $request->input('offset', 1),
            filters: array_filter([
                'user_id' => $customerId,
                LoyaltyPointService::FILTER_ENTRY_TYPE => $request->input('entry_type'),
                LoyaltyPointService::FILTER_CREATED_BETWEEN => $range,
            ]),
        );

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: [
                'data' => LoyaltyPointResource::collection($entries),
                'params' => $this->paramsFormatter($request->only(['entry_type', 'start_date', 'end_date'])),
                'pagination' => $this->paginateFormatter($entries),
            ],
        );
    }

    private function isActive(): bool
    {
        return (int) getWebConfig(name: 'loyalty_point_status') === 1;
    }
}
