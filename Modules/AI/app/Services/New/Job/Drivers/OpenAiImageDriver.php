<?php

namespace Modules\AI\app\Services\New\Job\Drivers;

use Illuminate\Support\Facades\Http;
use Modules\AI\app\Exceptions\ImageEnhancementException;
use Modules\AI\app\Models\AiJob;
use Throwable;

class OpenAiImageDriver implements ImageEnhancementDriver
{
    public const MODE_WHITE_BACKGROUND = 'white_background';

    public const MODE_REMOVE_BACKGROUND = 'remove_background';

    public const MODE_ENHANCE = 'enhance';

    public const MODES = [self::MODE_WHITE_BACKGROUND, self::MODE_REMOVE_BACKGROUND, self::MODE_ENHANCE];

    private const ENDPOINT = 'https://api.openai.com/v1/images/edits';

    private const PROMPTS = [
        self::MODE_WHITE_BACKGROUND => 'Isolate the product and place it centered on a clean pure white background (#FFFFFF) with a soft natural contact shadow and even studio lighting. Keep the product itself exactly as it is: same shape, colours, logos, text and proportions. Do not add or remove any part of the product. High resolution catalogue photo.',
        self::MODE_REMOVE_BACKGROUND => 'Remove the background completely and return only the product on a fully transparent background with clean edges. Keep the product itself exactly as it is: same shape, colours, logos, text and proportions.',
        self::MODE_ENHANCE => 'Improve the photo quality of this product image: balanced exposure, accurate colours, sharper detail and reduced noise. Keep the product and its background composition exactly as they are. Do not add or remove anything.',
    ];

    public function __construct(
        private readonly string $apiKey,
        private readonly string $model,
    ) {}

    public function enhance(string $imageContents, string $mime, string $mode, array $options): array
    {
        $fields = [
            ['name' => 'model', 'contents' => $this->model],
            ['name' => 'prompt', 'contents' => self::PROMPTS[$mode] ?? self::PROMPTS[self::MODE_WHITE_BACKGROUND]],
            ['name' => 'size', 'contents' => $options['size'] ?? '1024x1024'],
            ['name' => 'quality', 'contents' => $options['quality'] ?? 'high'],
            ['name' => 'output_format', 'contents' => 'png'],
            ['name' => 'n', 'contents' => '1'],
        ];

        if ($mode === self::MODE_REMOVE_BACKGROUND) {
            $fields[] = ['name' => 'background', 'contents' => 'transparent'];
        }

        try {
            $response = Http::withToken($this->apiKey)
                ->timeout(170)
                ->asMultipart()
                ->attach('image[]', $imageContents, 'product.'.($mime === 'image/png' ? 'png' : ($mime === 'image/webp' ? 'webp' : 'jpg')), ['Content-Type' => $mime])
                ->post(self::ENDPOINT, $fields);
        } catch (Throwable $exception) {
            throw new ImageEnhancementException('provider_unreachable', 'The image provider could not be reached.');
        }

        if (! $response->successful()) {
            throw new ImageEnhancementException('provider_http_'.$response->status(), (string) ($response->json('error.message') ?? 'The image provider rejected the request.'));
        }

        $encoded = $response->json('data.0.b64_json');
        $contents = is_string($encoded) ? base64_decode($encoded, true) : false;

        if ($contents === false || $contents === '') {
            throw new ImageEnhancementException('provider_empty_result', 'The image provider returned no image.');
        }

        return ['contents' => $contents, 'provider' => 'openai', 'model' => $this->model];
    }
}
