<?php

namespace Modules\AI\app\Http\Controllers\RestAPI\v6\Vendor;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AI\app\Services\New\Job\AiJobSettingsService;
use Modules\AI\app\Services\New\Job\AiUsageLedgerService;

class AiUsageController extends BaseApiController
{
    public function __construct(
        private readonly AiUsageLedgerService $ledgerService,
        private readonly AiJobSettingsService $settings,
    ) {}

    public function getUsage(Request $request): JsonResponse
    {
        $sellerId = (int) $request->attributes->get('seller')->id;
        $args = $this->listArgs($request, maxLimit: 50);
        $entries = $this->ledgerService->getListForSeller($sellerId, $args['limit'], $args['offset']);

        return $this->responseFormatter(
            config: config('response.data_fetched'),
            content: [
                'data' => [
                    'balance' => $this->ledgerService->getBalance($sellerId),
                    'credit_costs' => [
                        'image_job' => (int) $this->settings->value('image_job_credits'),
                        'catalogue_job' => (int) $this->settings->value('catalogue_job_credits'),
                    ],
                    'max_regenerations_per_job' => (int) $this->settings->value('max_regenerations'),
                    'entries' => $entries->getCollection()->map(fn ($entry) => [
                        'id' => $entry->id,
                        'job_id' => $entry->job_id,
                        'kind' => $entry->kind,
                        'entry_type' => $entry->entry_type,
                        'credits' => $entry->credits,
                        'cost_amount' => $entry->cost_amount,
                        'currency' => $entry->currency,
                        'note' => $entry->note,
                        'created_at' => $entry->created_at,
                    ])->values(),
                ],
                'pagination' => $this->paginateFormatter($entries),
            ],
        );
    }
}
