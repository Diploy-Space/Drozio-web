<?php

namespace Modules\AI\app\Services\New\Job;

use Modules\AI\app\Exceptions\ImageEnhancementException;
use Modules\AI\app\Models\AiJob;
use Modules\AI\app\Models\AiProviderConfig;
use Modules\AI\app\Models\MediaAsset;
use Modules\AI\app\Services\New\Job\Drivers\ImageEnhancementDriver;
use Modules\AI\app\Services\New\Job\Drivers\OpenAiImageDriver;
use Throwable;

class ImageJobProcessor
{
    public function __construct(
        private readonly AiJobService $jobService,
        private readonly AiJobLifecycleService $lifecycle,
        private readonly AiProviderConfigService $providerConfigService,
        private readonly MediaAssetService $mediaAssetService,
        private readonly AiJobSettingsService $settings,
    ) {}

    public function process(int $jobId): void
    {
        $job = $this->jobService->claimForProcessing($jobId);

        if ($job === null) {
            return;
        }

        try {
            $config = $this->providerConfigService->findActive(AiProviderConfig::CAPABILITY_IMAGE_ENHANCEMENT);

            if ($config === null || blank($config->api_key)) {
                $this->lifecycle->fail($job, 'provider_not_configured', 'No image enhancement provider is configured.');

                return;
            }

            $original = $this->mediaAssetService->find($job->original_asset_id);
            $contents = $original === null ? null : $this->mediaAssetService->read($original);

            if ($contents === null) {
                $this->lifecycle->fail($job, 'original_missing', 'The original image is no longer available.');

                return;
            }

            $this->jobService->updateProgress($job->id, 30);

            $result = $this->driver($config)->enhance($contents, $original->mime, $job->mode, [
                'size' => $this->settings->value('image_output_size'),
                'quality' => $config->settings['quality'] ?? 'high',
            ]);

            $this->jobService->updateProgress($job->id, 80);

            $draft = $this->mediaAssetService->storeBinary($job->seller_id, $result['contents'], MediaAsset::KIND_GENERATED, $job->id);

            if ($draft === null) {
                $this->lifecycle->fail($job, 'invalid_output', 'The provider returned something that is not a usable image.');

                return;
            }

            $this->lifecycle->complete($job, [
                'draft_asset_id' => $draft->id,
                'provider' => $result['provider'].':'.$result['model'],
                'cost_amount' => (float) $job->cost_amount + (float) $config->cost_per_job,
            ]);
        } catch (ImageEnhancementException $exception) {
            $this->lifecycle->fail($job, $exception->errorCode, $exception->getMessage());
        } catch (Throwable $exception) {
            report($exception);
            $this->lifecycle->fail($job, 'unexpected_error', 'The image could not be processed.');
        }
    }

    private function driver(AiProviderConfig $config): ImageEnhancementDriver
    {
        return match ($config->driver) {
            AiProviderConfigService::DRIVER_OPENAI_IMAGES => new OpenAiImageDriver($config->api_key, $config->model ?: 'gpt-image-1'),
            default => throw new ImageEnhancementException('provider_unsupported', 'The configured image provider is not supported.'),
        };
    }
}
