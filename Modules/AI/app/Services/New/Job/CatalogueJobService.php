<?php

namespace Modules\AI\app\Services\New\Job;

use App\Services\New\CategoryService;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Exceptions\CreditHoldFailedException;
use Modules\AI\AIProviders\AIProviderManager;
use Modules\AI\app\Jobs\ProcessAiCatalogueJob;
use Modules\AI\app\Models\AiJob;
use Modules\AI\app\Models\MediaAsset;
use Throwable;

class CatalogueJobService
{
    public const REASON_PROVIDER_NOT_CONFIGURED = 'provider_not_configured';

    public const REASON_NOTHING_TO_ANALYSE = 'nothing_to_analyse';

    public const REASON_INVALID_IMAGE = 'invalid_image';

    public const REASON_INSUFFICIENT_CREDITS = 'insufficient_credits';

    public const REASON_NOT_FOUND = 'job_not_found';

    public const REASON_NOT_EDITABLE = 'job_not_editable';

    public const REASON_NOT_READY = 'job_not_ready_for_approval';

    public const REASON_CATEGORY_NOT_FOUND = 'category_not_found';

    private const EDITABLE = ['title', 'description', 'brand', 'attributes', 'tags', 'extracted'];

    public function __construct(
        private readonly AiJobService $jobService,
        private readonly AiJobSettingsService $settings,
        private readonly MediaAssetService $mediaAssetService,
        private readonly AiUsageLedgerService $ledgerService,
        private readonly AIProviderManager $providerManager,
        private readonly CategoryService $categoryService,
    ) {}

    public function create(int $sellerId, ?UploadedFile $image, array $input): array
    {
        if (! $this->providerAvailable()) {
            return $this->failure(self::REASON_PROVIDER_NOT_CONFIGURED);
        }

        $hasText = filled($input['notes'] ?? null) || filled($input['name_hint'] ?? null);

        if ($image === null && ! $hasText) {
            return $this->failure(self::REASON_NOTHING_TO_ANALYSE);
        }

        $credits = (int) $this->settings->value('catalogue_job_credits');

        if (! $this->ledgerService->canAfford($sellerId, $credits)) {
            return $this->failure(self::REASON_INSUFFICIENT_CREDITS);
        }

        try {
            $outcome = DB::transaction(function () use ($sellerId, $image, $input, $credits): array {
                $original = null;

                if ($image !== null) {
                    $original = $this->mediaAssetService->storeUpload($sellerId, $image, MediaAsset::KIND_ORIGINAL);

                    if ($original === null) {
                        return $this->failure(self::REASON_INVALID_IMAGE);
                    }
                }

                $job = $this->jobService->create([
                    'seller_id' => $sellerId,
                    'kind' => AiJob::KIND_CATALOGUE,
                    'original_asset_id' => $original?->id,
                    'credits_held' => $credits,
                    'input' => array_filter([
                        'notes' => $input['notes'] ?? null,
                        'name_hint' => $input['name_hint'] ?? null,
                        'category_hint' => $input['category_hint'] ?? null,
                        'language' => $input['language'] ?? null,
                    ]),
                ]);

                if ($original !== null) {
                    $this->mediaAssetService->attachToJob($original->id, $job->id);
                }

                $entry = $this->ledgerService->hold($sellerId, $job->id, AiJob::KIND_CATALOGUE, $credits, (float) $this->settings->value('catalogue_job_cost'), 'USD', 'catalogue');

                if ($entry === null) {
                    throw new CreditHoldFailedException();
                }

                return ['status' => true, 'job' => $job];
            });
        } catch (CreditHoldFailedException) {
            return $this->failure(self::REASON_INSUFFICIENT_CREDITS);
        }

        if ($outcome['status']) {
            ProcessAiCatalogueJob::dispatch($outcome['job']->id)->afterCommit();
        }

        return $outcome;
    }

    public function updateDraft(int $sellerId, int $jobId, array $edits): array
    {
        $job = $this->jobService->findForSeller($jobId, $sellerId);

        if ($job === null || $job->kind !== AiJob::KIND_CATALOGUE) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if ($job->status !== AiJob::STATUS_COMPLETED) {
            return $this->failure(self::REASON_NOT_EDITABLE);
        }

        $draft = $job->draft ?? [];

        foreach (self::EDITABLE as $field) {
            if (array_key_exists($field, $edits)) {
                $draft[$field] = $edits[$field];
            }
        }

        if (array_key_exists('category_id', $edits)) {
            if ($edits['category_id'] === null) {
                $draft['category'] = null;
            } else {
                $category = $this->categoryService->find($edits['category_id']);

                if ($category === null) {
                    return $this->failure(self::REASON_CATEGORY_NOT_FOUND);
                }

                $draft['category'] = ['id' => $category->id, 'name' => $category->name];
            }
        }

        $draft['edited_by_vendor'] = true;

        return ['status' => true, 'job' => $this->jobService->update($job->id, ['draft' => $draft])];
    }

    public function approve(int $sellerId, int $jobId): array
    {
        $job = $this->jobService->findForSeller($jobId, $sellerId);

        if ($job === null || $job->kind !== AiJob::KIND_CATALOGUE) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if ($job->isFinal()) {
            return ['status' => true, 'job' => $job];
        }

        if ($job->status !== AiJob::STATUS_COMPLETED || blank($job->draft['title'] ?? null)) {
            return $this->failure(self::REASON_NOT_READY);
        }

        return ['status' => true, 'job' => $this->jobService->update($job->id, ['status' => AiJob::STATUS_APPROVED, 'approved_at' => now()])];
    }

    private function providerAvailable(): bool
    {
        try {
            $this->providerManager->getAvailableProviderObject();

            return true;
        } catch (Throwable) {
            return false;
        }
    }

    private function failure(string $reason): array
    {
        return ['status' => false, 'reason' => $reason];
    }
}
