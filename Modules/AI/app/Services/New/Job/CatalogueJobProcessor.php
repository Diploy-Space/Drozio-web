<?php

namespace Modules\AI\app\Services\New\Job;

use App\Services\New\CategoryService;
use Illuminate\Support\Facades\URL;
use Modules\AI\AIProviders\AIProviderManager;
use Modules\AI\app\Models\AiJob;
use Throwable;

class CatalogueJobProcessor
{
    public const MAX_TITLE_LENGTH = 120;

    public function __construct(
        private readonly AiJobService $jobService,
        private readonly AiJobLifecycleService $lifecycle,
        private readonly MediaAssetService $mediaAssetService,
        private readonly AIProviderManager $providerManager,
        private readonly CategoryService $categoryService,
        private readonly AiJobSettingsService $settings,
    ) {}

    public function process(int $jobId): void
    {
        $job = $this->jobService->claimForProcessing($jobId);

        if ($job === null) {
            return;
        }

        try {
            $provider = $this->providerManager->getAvailableProviderObject();
            $this->jobService->updateProgress($job->id, 30);

            $raw = $provider->generate($this->prompt($job), $this->imageUrl($job));
            $parsed = $this->parse($raw);

            if ($parsed === null) {
                $this->lifecycle->fail($job, 'unparseable_output', 'The AI provider did not return a usable catalogue draft.');

                return;
            }

            $this->jobService->updateProgress($job->id, 80);

            $this->lifecycle->complete($job, [
                'draft' => $this->normalize($parsed),
                'provider' => $provider->getName(),
                'cost_amount' => (float) $job->cost_amount + (float) $this->settings->value('catalogue_job_cost'),
            ]);
        } catch (Throwable $exception) {
            report($exception);
            $this->lifecycle->fail($job, 'provider_error', 'The AI provider could not produce a catalogue draft.');
        }
    }

    public function parse(string $raw): ?array
    {
        $text = trim($raw);
        $text = preg_replace('/^```(?:json)?\s*|\s*```$/i', '', $text) ?? $text;

        $start = strpos($text, '{');
        $end = strrpos($text, '}');

        if ($start === false || $end === false || $end <= $start) {
            return null;
        }

        $decoded = json_decode(substr($text, $start, $end - $start + 1), true);

        return is_array($decoded) && filled($decoded['title'] ?? null) ? $decoded : null;
    }

    public function normalize(array $parsed): array
    {
        $category = $this->matchCategory($parsed['category'] ?? null);

        return [
            'title' => mb_substr(trim((string) ($parsed['title'] ?? '')), 0, self::MAX_TITLE_LENGTH),
            'description' => trim((string) ($parsed['description'] ?? '')),
            'brand' => $this->nullableString($parsed['brand'] ?? null),
            'category' => $category,
            'category_name_suggested' => $this->nullableString($parsed['category'] ?? null),
            'attributes' => $this->attributes($parsed['attributes'] ?? []),
            'extracted' => $this->extracted($parsed['extracted'] ?? []),
            'tags' => array_slice(array_values(array_filter(array_map(fn ($tag) => $this->nullableString($tag), (array) ($parsed['tags'] ?? [])))), 0, 8),
            'confidence' => is_numeric($parsed['confidence'] ?? null) ? max(0, min(1, (float) $parsed['confidence'])) : null,
        ];
    }

    private function prompt(AiJob $job): string
    {
        $input = $job->input ?? [];
        $hints = array_filter([
            'Seller notes' => $input['notes'] ?? null,
            'Product name hint' => $input['name_hint'] ?? null,
            'Category hint' => $input['category_hint'] ?? null,
        ]);
        $hintText = $hints === [] ? 'No extra notes were given.' : collect($hints)->map(fn ($value, $label) => $label.': '.$value)->implode("\n");
        $language = $input['language'] ?? 'English';

        return "You are a product catalogue assistant for an online marketplace. Study the product described below (and the attached photo, if any) and write a catalogue draft in {$language}.\n"
            ."{$hintText}\n\n"
            ."Return ONLY one JSON object, no markdown, with exactly these keys: "
            .'"title" (max '.self::MAX_TITLE_LENGTH.' characters, no promotional claims), '
            .'"description" (plain text, 60 to 180 words, factual, based only on what is visible or stated), '
            .'"category" (one best-fit product category name), '
            .'"brand" (only if clearly visible or stated, otherwise null), '
            .'"attributes" (array of {"name","value"} such as Colour, Material, Size), '
            .'"extracted" (object with any of: color, material, size, weight, dimensions, quantity, model), '
            .'"tags" (up to 8 short search keywords), '
            .'"confidence" (number between 0 and 1). '
            .'Never invent specifications you cannot see or were not told.';
    }

    private function imageUrl(AiJob $job): ?string
    {
        if ($job->original_asset_id === null) {
            return null;
        }

        return URL::temporarySignedRoute('ai.assets.signed', now()->addMinutes(10), ['assetId' => $job->original_asset_id]);
    }

    private function matchCategory(?string $name): ?array
    {
        if (blank($name)) {
            return null;
        }

        $match = $this->categoryService->getList(searchValue: trim($name), dataLimit: 1)->first();

        return $match === null ? null : ['id' => $match->id, 'name' => $match->name];
    }

    private function attributes(mixed $attributes): array
    {
        return collect((array) $attributes)
            ->filter(fn ($row) => is_array($row) && filled($row['name'] ?? null) && filled($row['value'] ?? null))
            ->map(fn ($row) => ['name' => mb_substr((string) $row['name'], 0, 60), 'value' => mb_substr((string) $row['value'], 0, 120)])
            ->take(15)
            ->values()
            ->all();
    }

    private function extracted(mixed $extracted): array
    {
        return collect((array) $extracted)
            ->only(['color', 'material', 'size', 'weight', 'dimensions', 'quantity', 'model'])
            ->map(fn ($value) => is_scalar($value) ? mb_substr((string) $value, 0, 120) : null)
            ->filter()
            ->all();
    }

    private function nullableString(mixed $value): ?string
    {
        return is_scalar($value) && trim((string) $value) !== '' ? mb_substr(trim((string) $value), 0, 191) : null;
    }
}
