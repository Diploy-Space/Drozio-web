<?php

namespace Modules\AI\app\Services\New\Job;

use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Exceptions\CreditHoldFailedException;
use Modules\AI\app\Jobs\ProcessAiImageJob;
use Modules\AI\app\Models\AiJob;
use Modules\AI\app\Models\AiProviderConfig;
use Modules\AI\app\Models\AiUsageEntry;
use Modules\AI\app\Models\MediaAsset;

class ImageJobService
{
    public const REASON_PROVIDER_NOT_CONFIGURED = 'provider_not_configured';

    public const REASON_INVALID_IMAGE = 'invalid_image';

    public const REASON_PRODUCT_NOT_FOUND = 'product_not_found';

    public const REASON_INSUFFICIENT_CREDITS = 'insufficient_credits';

    public const REASON_NOT_FOUND = 'job_not_found';

    public const REASON_NOT_REGENERABLE = 'job_not_regenerable';

    public const REASON_REGENERATION_LIMIT = 'regeneration_limit_reached';

    public const REASON_NOT_READY = 'job_not_ready_for_approval';

    public const APPLY_GALLERY = 'gallery';

    public const APPLY_THUMBNAIL = 'thumbnail';

    public function __construct(
        private readonly AiJobService $jobService,
        private readonly AiJobSettingsService $settings,
        private readonly AiProviderConfigService $providerConfigService,
        private readonly MediaAssetService $mediaAssetService,
        private readonly AiUsageLedgerService $ledgerService,
    ) {}

    public function create(int $sellerId, UploadedFile $image, string $mode, ?int $productId): array
    {
        $config = $this->providerConfigService->findActive(AiProviderConfig::CAPABILITY_IMAGE_ENHANCEMENT);

        if ($config === null || blank($config->api_key)) {
            return $this->failure(self::REASON_PROVIDER_NOT_CONFIGURED);
        }

        if ($productId !== null && ! $this->sellerOwnsProduct($sellerId, $productId)) {
            return $this->failure(self::REASON_PRODUCT_NOT_FOUND);
        }

        $credits = (int) $this->settings->value('image_job_credits');

        if (! $this->ledgerService->canAfford($sellerId, $credits)) {
            return $this->failure(self::REASON_INSUFFICIENT_CREDITS);
        }

        try {
            $outcome = DB::transaction(function () use ($sellerId, $image, $mode, $productId, $credits, $config): array {
                $original = $this->mediaAssetService->storeUpload($sellerId, $image, MediaAsset::KIND_ORIGINAL);

                if ($original === null) {
                    return $this->failure(self::REASON_INVALID_IMAGE);
                }

                $job = $this->jobService->create([
                    'seller_id' => $sellerId,
                    'kind' => AiJob::KIND_IMAGE,
                    'mode' => $mode,
                    'product_id' => $productId,
                    'original_asset_id' => $original->id,
                    'credits_held' => $credits,
                    'input' => ['original_name' => mb_substr($image->getClientOriginalName(), 0, 120)],
                ]);

                $this->mediaAssetService->attachToJob($original->id, $job->id);

                $entry = $this->ledgerService->hold($sellerId, $job->id, AiJob::KIND_IMAGE, $credits, (float) $config->cost_per_job, $config->currency, $config->driver);

                if ($entry === null) {
                    throw new CreditHoldFailedException();
                }

                return ['status' => true, 'job' => $job];
            });
        } catch (CreditHoldFailedException) {
            return $this->failure(self::REASON_INSUFFICIENT_CREDITS);
        }

        if ($outcome['status']) {
            ProcessAiImageJob::dispatch($outcome['job']->id)->afterCommit();
        }

        return $outcome;
    }

    public function regenerate(int $sellerId, int $jobId): array
    {
        $job = $this->jobService->findForSeller($jobId, $sellerId);

        if ($job === null || $job->kind !== AiJob::KIND_IMAGE) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if (! $job->canBeRegenerated()) {
            return $this->failure(self::REASON_NOT_REGENERABLE);
        }

        if ($job->regenerate_count >= (int) $this->settings->value('max_regenerations')) {
            return $this->failure(self::REASON_REGENERATION_LIMIT);
        }

        $config = $this->providerConfigService->findActive(AiProviderConfig::CAPABILITY_IMAGE_ENHANCEMENT);

        if ($config === null || blank($config->api_key)) {
            return $this->failure(self::REASON_PROVIDER_NOT_CONFIGURED);
        }

        $credits = (int) $this->settings->value('image_job_credits');

        $outcome = DB::transaction(function () use ($job, $sellerId, $credits, $config): array {
            $entry = $this->ledgerService->hold($sellerId, $job->id, AiJob::KIND_IMAGE, $credits, (float) $config->cost_per_job, $config->currency, $config->driver);

            if ($entry === null) {
                return $this->failure(self::REASON_INSUFFICIENT_CREDITS);
            }

            $restarted = $this->jobService->startRegeneration($job, $credits);

            if ($restarted === null) {
                $this->ledgerService->refund($sellerId, $job->id, AiJob::KIND_IMAGE, $credits, $config->currency, 'regeneration_conflict');

                return $this->failure(self::REASON_NOT_REGENERABLE);
            }

            return ['status' => true, 'job' => $restarted];
        });

        if ($outcome['status']) {
            ProcessAiImageJob::dispatch($outcome['job']->id)->afterCommit();
        }

        return $outcome;
    }

    public function approve(int $sellerId, int $jobId, ?string $applyTo): array
    {
        $job = $this->jobService->findForSeller($jobId, $sellerId, ['draftAsset']);

        if ($job === null || $job->kind !== AiJob::KIND_IMAGE) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if ($job->isFinal()) {
            return ['status' => true, 'job' => $job];
        }

        if ($job->status !== AiJob::STATUS_COMPLETED || $job->draftAsset === null) {
            return $this->failure(self::REASON_NOT_READY);
        }

        $directory = $applyTo === self::APPLY_THUMBNAIL ? MediaAssetService::THUMBNAIL_DIRECTORY : MediaAssetService::PUBLIC_DIRECTORY;
        $published = $this->mediaAssetService->publish($job->draftAsset, $directory);

        if ($published === null) {
            return $this->failure(self::REASON_NOT_READY);
        }

        DB::transaction(function () use ($job, $published, $applyTo, $sellerId): void {
            $this->jobService->update($job->id, ['status' => AiJob::STATUS_APPROVED, 'approved_at' => now(), 'published_asset_id' => $published->id]);

            if ($job->product_id !== null && $applyTo !== null) {
                $this->applyToProduct($sellerId, $job->product_id, $this->mediaAssetService->publicName($published), $applyTo);
            }
        });

        return ['status' => true, 'job' => $this->jobService->findForSeller($jobId, $sellerId, ['publishedAsset'])];
    }

    private function applyToProduct(int $sellerId, int $productId, string $imageName, string $applyTo): void
    {
        $product = Product::query()->where('id', $productId)->where('user_id', $sellerId)->where('added_by', 'seller')->lockForUpdate()->first();

        if ($product === null) {
            return;
        }

        if ($applyTo === self::APPLY_THUMBNAIL) {
            $product->update(['thumbnail' => $imageName, 'thumbnail_storage_type' => 'public']);

            return;
        }

        $images = collect(json_decode((string) $product->getRawOriginal('images'), true) ?: [])
            ->map(fn ($image) => is_array($image) ? $image : ['image_name' => $image, 'storage' => 'public'])
            ->push(['image_name' => $imageName, 'storage' => 'public'])
            ->values()
            ->all();

        $product->update(['images' => json_encode($images)]);
    }

    private function sellerOwnsProduct(int $sellerId, int $productId): bool
    {
        return Product::query()->where('id', $productId)->where('user_id', $sellerId)->where('added_by', 'seller')->exists();
    }

    private function failure(string $reason): array
    {
        return ['status' => false, 'reason' => $reason];
    }
}
