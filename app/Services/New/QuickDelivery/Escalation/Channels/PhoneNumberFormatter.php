<?php

namespace App\Services\New\QuickDelivery\Escalation\Channels;

class PhoneNumberFormatter
{
    public function toInternational(?string $phone): ?string
    {
        $phone = trim((string) $phone);

        if ($phone === '') {
            return null;
        }

        $digits = preg_replace('/\D+/', '', $phone);

        if (str_starts_with($phone, '+')) {
            return $this->valid('+'.$digits);
        }

        $callingCode = preg_replace('/\D+/', '', (string) config('quick_delivery.default_calling_code', ''));

        if ($callingCode === '') {
            return null;
        }

        return $this->valid('+'.$callingCode.ltrim($digits, '0'));
    }

    private function valid(string $number): ?string
    {
        return preg_match('/^\+[1-9]\d{7,14}$/', $number) === 1 ? $number : null;
    }
}
