<?php

namespace App\Services\New\QuickDelivery\Escalation\Channels;

use App\Services\New\QuickDelivery\Escalation\EscalationChannel;
use App\Services\New\QuickDelivery\Escalation\ProviderSettingsService;
use Illuminate\Support\Facades\Http;
use Throwable;

class WhatsAppChannel implements EscalationChannel
{
    public function __construct(
        private readonly ProviderSettingsService $settings,
        private readonly PhoneNumberFormatter $phoneFormatter,
    ) {}

    public function send(array $context): array
    {
        $config = $this->settings->get(ProviderSettingsService::PROVIDER_WHATSAPP);

        if ((int) $config['status'] !== 1 || $config['phone_number_id'] === '' || $config['access_token'] === '' || $config['template_name'] === '') {
            return $this->failure('provider_not_configured');
        }

        $to = $this->phoneFormatter->toInternational($context['seller_phone'] ?? null);

        if ($to === null) {
            return $this->failure('seller_phone_invalid');
        }

        try {
            $response = Http::withToken($config['access_token'])
                ->acceptJson()
                ->timeout(10)
                ->post("https://graph.facebook.com/{$config['api_version']}/{$config['phone_number_id']}/messages", [
                    'messaging_product' => 'whatsapp',
                    'to' => ltrim($to, '+'),
                    'type' => 'template',
                    'template' => [
                        'name' => $config['template_name'],
                        'language' => ['code' => $config['template_language']],
                        'components' => [[
                            'type' => 'body',
                            'parameters' => [
                                ['type' => 'text', 'text' => (string) $context['order_id']],
                                ['type' => 'text', 'text' => (string) max(1, (int) ceil($context['waiting_seconds'] / 60))],
                            ],
                        ]],
                    ],
                ]);
        } catch (Throwable $exception) {
            return $this->failure($exception::class);
        }

        return [
            'ok' => $response->successful(),
            'provider' => 'whatsapp_meta_cloud',
            'reference' => $response->json('messages.0.id'),
            'response' => ['status' => $response->status(), 'body' => $response->json()],
            'error' => $response->successful() ? null : 'provider_http_'.$response->status(),
        ];
    }

    private function failure(string $error): array
    {
        return ['ok' => false, 'provider' => 'whatsapp_meta_cloud', 'reference' => null, 'response' => [], 'error' => $error];
    }
}
