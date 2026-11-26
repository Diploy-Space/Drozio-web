<?php

namespace Modules\AI\app\Http\Controllers\RestAPI\v6\Vendor;

use App\Http\Controllers\RestAPI\v6\BaseApiController;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Modules\AI\app\Http\Requests\Vendor\AiJob\ImageApproveRequest;
use Modules\AI\app\Http\Requests\Vendor\AiJob\ImageCreateRequest;
use Modules\AI\app\Http\Resources\Vendor\AiJobResource;
use Modules\AI\app\Models\AiJob;
use Modules\AI\app\Services\New\Job\AiJobService;
use Modules\AI\app\Services\New\Job\Drivers\OpenAiImageDriver;
use Modules\AI\app\Services\New\Job\ImageJobService;

class AiImageJobController extends BaseApiController
{
    public function __construct(
        private readonly ImageJobService $imageJobService,
        private readonly AiJobService $jobService,
    ) {}

    public function create(ImageCreateRequest $request): JsonResponse
    {
        $result = $this->imageJobService->create(
            sellerId: (int) $request->attributes->get('seller')->id,
            image: $request->file('image'),
            mode: $request->input('mode', OpenAiImageDriver::MODE_WHITE_BACKGROUND),
            productId: $request->filled('product_id') ? $request->integer('product_id') : null,
        );

        return $this->respond($result, 'response.default_store_200');
    }

    public function find(Request $request, int $jobId): JsonResponse
    {
        $job = $this->jobService->findForSeller($jobId, (int) $request->attributes->get('seller')->id, ['publishedAsset']);

        if ($job === null || $job->kind !== AiJob::KIND_IMAGE) {
            return $this->responseFormatter(config: config('response.not_found_404'));
        }

        return $this->responseFormatter(config: config('response.data_fetched'), content: ['data' => new AiJobResource($job)]);
    }

    public function regenerate(Request $request, int $jobId): JsonResponse
    {
        return $this->respond($this->imageJobService->regenerate((int) $request->attributes->get('seller')->id, $jobId), 'response.data_updated');
    }

    public function approve(ImageApproveRequest $request, int $jobId): JsonResponse
    {
        return $this->respond($this->imageJobService->approve((int) $request->attributes->get('seller')->id, $jobId, $request->input('apply_to')), 'response.data_updated');
    }

    private function respond(array $result, string $successConfig): JsonResponse
    {
        if (! $result['status']) {
            return $this->responseFormatter(
                config: config($result['reason'] === ImageJobService::REASON_NOT_FOUND ? 'response.not_found_404' : 'response.unprocessable_entity_422'),
                errors: [['error_code' => $result['reason'], 'message' => $this->message($result['reason'])]],
            );
        }

        return $this->responseFormatter(config: config($successConfig), content: ['data' => new AiJobResource($result['job'])]);
    }

    private function message(string $reason): string
    {
        return match ($reason) {
            ImageJobService::REASON_PROVIDER_NOT_CONFIGURED => translate('Image enhancement is not available right now'),
            ImageJobService::REASON_INVALID_IMAGE => translate('The uploaded file is not a usable image'),
            ImageJobService::REASON_PRODUCT_NOT_FOUND => translate('Product not found'),
            ImageJobService::REASON_INSUFFICIENT_CREDITS => translate('You do not have enough AI credits left this month'),
            ImageJobService::REASON_NOT_FOUND => translate('Job not found'),
            ImageJobService::REASON_NOT_REGENERABLE => translate('This job cannot be regenerated right now'),
            ImageJobService::REASON_REGENERATION_LIMIT => translate('You have reached the regeneration limit for this job'),
            ImageJobService::REASON_NOT_READY => translate('The enhanced image is not ready to approve'),
            default => translate('Something went wrong'),
        };
    }
}
