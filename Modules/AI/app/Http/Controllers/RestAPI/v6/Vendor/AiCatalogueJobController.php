<?php

namespace Modules\AI\app\Http\Controllers\RestAPI\v6\Vendor;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AI\app\Http\Requests\Vendor\AiJob\CatalogueCreateRequest;
use Modules\AI\app\Http\Requests\Vendor\AiJob\CatalogueUpdateRequest;
use Modules\AI\app\Http\Resources\Vendor\AiJobResource;
use Modules\AI\app\Models\AiJob;
use Modules\AI\app\Services\New\Job\AiJobService;
use Modules\AI\app\Services\New\Job\CatalogueJobService;

class AiCatalogueJobController extends BaseApiController
{
    public function __construct(
        private readonly CatalogueJobService $catalogueJobService,
        private readonly AiJobService $jobService,
    ) {}

    public function create(CatalogueCreateRequest $request): JsonResponse
    {
        $result = $this->catalogueJobService->create(
            (int) $request->attributes->get('seller')->id,
            $request->file('image'),
            $request->only(['notes', 'name_hint', 'category_hint', 'language']),
        );

        return $this->respond($result, 'response.default_store_200');
    }

    public function find(Request $request, int $jobId): JsonResponse
    {
        $job = $this->jobService->findForSeller($jobId, (int) $request->attributes->get('seller')->id);

        if ($job === null || $job->kind !== AiJob::KIND_CATALOGUE) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new AiJobResource($job)]);
    }

    public function update(CatalogueUpdateRequest $request, int $jobId): JsonResponse
    {
        return $this->respond(
            $this->catalogueJobService->updateDraft((int) $request->attributes->get('seller')->id, $jobId, $request->validated()),
            'response.data_updated',
        );
    }

    public function approve(Request $request, int $jobId): JsonResponse
    {
        return $this->respond($this->catalogueJobService->approve((int) $request->attributes->get('seller')->id, $jobId), 'response.data_updated');
    }

    private function respond(array $result, string $successConfig): JsonResponse
    {
        if (! $result['status']) {
            return $this->responseFormatter(
                config: config($result['reason'] === CatalogueJobService::REASON_NOT_FOUND ? 'response.not_found_404' : 'response.unprocessable_entity_422'),
                errors: [['error_code' => $result['reason'], 'message' => $this->message($result['reason'])]],
            );
        }

        return $this->responseFormatter(config: config($successConfig), content: ['data' => new AiJobResource($result['job'])]);
    }

    private function message(string $reason): string
    {
        return match ($reason) {
            CatalogueJobService::REASON_PROVIDER_NOT_CONFIGURED => translate('Smart catalogue is not available right now'),
            CatalogueJobService::REASON_NOTHING_TO_ANALYSE => translate('Send a photo or some product notes to analyse'),
            CatalogueJobService::REASON_INVALID_IMAGE => translate('The uploaded file is not a usable image'),
            CatalogueJobService::REASON_INSUFFICIENT_CREDITS => translate('You do not have enough AI credits left this month'),
            CatalogueJobService::REASON_NOT_FOUND => translate('Job not found'),
            CatalogueJobService::REASON_NOT_EDITABLE => translate('The draft can only be edited once it has finished generating'),
            CatalogueJobService::REASON_NOT_READY => translate('The catalogue draft is not ready to approve'),
            CatalogueJobService::REASON_CATEGORY_NOT_FOUND => translate('Category not found'),
            default => translate('Something went wrong'),
        };
    }
}
