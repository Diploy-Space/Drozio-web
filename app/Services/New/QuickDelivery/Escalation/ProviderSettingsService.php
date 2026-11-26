<?php

namespace App\Services\New\QuickDelivery\Escalation;

use App\Services\New\BusinessSettingService;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Support\Facades\Crypt;

class ProviderSettingsService
{
    public const PROVIDER_WHATSAPP = 'whatsapp';

    public const PROVIDER_VOICE = 'voice';

    public const PROVIDERS = [self::PROVIDER_WHATSAPP, self::PROVIDER_VOICE];

    private const SETTING_KEYS = [
        self::PROVIDER_WHATSAPP => 'quick_whatsapp_config',
        self::PROVIDER_VOICE => 'quick_voice_config',
    ];

    private const SECRET_FIELDS = [
        self::PROVIDER_WHATSAPP => ['access_token'],
        self::PROVIDER_VOICE => ['auth_token'],
    ];

    private const DEFAULTS = [
        self::PROVIDER_WHATSAPP => [
            'status' => 0,
            'driver' => 'meta_cloud',
            'api_version' => 'v20.0',
            'phone_number_id' => '',
            'access_token' => '',
            'template_name' => '',
            'template_language' => 'en',
        ],
        self::PROVIDER_VOICE => [
            'status' => 0,
            'driver' => 'twilio',
            'account_sid' => '',
            'auth_token' => '',
            'from_number' => '',
            'message' => 'You have a new quick delivery order number :order waiting for your confirmation. Please open the app and accept it.',
            'language' => 'en-US',
        ],
    ];

    public function __construct(private readonly BusinessSettingService $businessSettingService) {}

    public function get(string $provider): array
    {
        $setting = $this->businessSettingService->findBy(params: ['type' => self::SETTING_KEYS[$provider]]);
        $stored = $setting ? (json_decode((string) $setting->value, true) ?: []) : [];

        foreach (self::SECRET_FIELDS[$provider] as $field) {
            if (! empty($stored[$field])) {
                $stored[$field] = $this->decrypt($stored[$field]);
            }
        }

        return array_merge(self::DEFAULTS[$provider], $stored);
    }

    public function getMasked(string $provider): array
    {
        $config = $this->get($provider);

        foreach (self::SECRET_FIELDS[$provider] as $field) {
            $config[$field.'_is_set'] = $config[$field] !== '';
            $config[$field] = '';
        }

        return $config;
    }

    public function save(string $provider, array $input): bool
    {
        $existing = $this->get($provider);
        $value = array_merge($existing, array_intersect_key($input, self::DEFAULTS[$provider]));

        foreach (self::SECRET_FIELDS[$provider] as $field) {
            $value[$field] = ($input[$field] ?? '') === '' ? $existing[$field] : $input[$field];
            $value[$field] = $value[$field] === '' ? '' : Crypt::encryptString($value[$field]);
        }

        $value['status'] = (int) ($input['status'] ?? 0);

        return $this->businessSettingService->updateOrInsert(
            params: ['type' => self::SETTING_KEYS[$provider]],
            data: ['value' => json_encode($value)],
        );
    }

    public function isEnabled(string $provider): bool
    {
        return (int) $this->get($provider)['status'] === 1;
    }

    private function decrypt(string $value): string
    {
        try {
            return Crypt::decryptString($value);
        } catch (DecryptException) {
            return '';
        }
    }
}
