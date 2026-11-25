<?php

namespace App\Services\New\QuickDelivery\Escalation\Channels;

use App\Services\New\QuickDelivery\Escalation\EscalationChannel;
use App\Services\New\QuickDelivery\Escalation\ProviderSettingsService;
use Illuminate\Support\Facades\Http;
use Throwable;

class VoiceChannel implements EscalationChannel
{
    public function __construct(
        private readonly ProviderSettingsService $settings,
        private readonly PhoneNumberFormatter $phoneFormatter,
    ) {}

    public function send(array $context): array
    {
        $config = $this->settings->get(ProviderSettingsService::PROVIDER_VOICE);

        if ((int) $config['status'] !== 1 || $config['account_sid'] === '' || $config['auth_token'] === '' || $config['from_number'] === '') {
            return $this->failure('provider_not_configured');
        }

        $to = $this->phoneFormatter->toInternational($context['seller_phone'] ?? null);

        if ($to === null) {
            return $this->failure('seller_phone_invalid');
        }

        $message = htmlspecialchars(str_replace(':order', (string) $context['order_id'], $config['message']), ENT_XML1);

        try {
            $response = Http::asForm()
                ->withBasicAuth($config['account_sid'], $config['auth_token'])
                ->timeout(10)
                ->post("https://api.twilio.com/2010-04-01/Accounts/{$config['account_sid']}/Calls.json", [
                    'To' => $to,
                    'From' => $config['from_number'],
                    'Twiml' => "<Response><Say language=\"{$config['language']}\">{$message}</Say></Response>",
                ]);
        } catch (Throwable $exception) {
            return $this->failure($exception::class);
        }

        return [
            'ok' => $response->successful(),
            'provider' => 'voice_twilio',
            'reference' => $response->json('sid'),
            'response' => ['status' => $response->status(), 'body' => $response->json()],
            'error' => $response->successful() ? null : 'provider_http_'.$response->status(),
        ];
    }

    private function failure(string $error): array
    {
        return ['ok' => false, 'provider' => 'voice_twilio', 'reference' => null, 'response' => [], 'error' => $error];
    }
}
