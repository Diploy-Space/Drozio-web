<?php

namespace App\Services\New\QuickDelivery\Escalation\Channels;

use App\Services\New\QuickDelivery\Escalation\EscalationChannel;
use Illuminate\Support\Facades\Mail;
use Throwable;

class EmailChannel implements EscalationChannel
{
    public function send(array $context): array
    {
        $email = $context['seller_email'] ?? null;

        if (blank($email) || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return $this->failure('seller_email_missing');
        }

        try {
            Mail::raw(
                translate('Quick delivery order #:order is waiting for your confirmation. Please open the seller app and accept or reject it.', ['order' => $context['order_id']]),
                fn ($message) => $message->to($email)->subject(translate('Quick delivery order #:order needs your action', ['order' => $context['order_id']])),
            );
        } catch (Throwable $exception) {
            return $this->failure($exception::class);
        }

        return ['ok' => true, 'provider' => 'mail', 'reference' => null, 'response' => ['to' => $email], 'error' => null];
    }

    private function failure(string $error): array
    {
        return ['ok' => false, 'provider' => 'mail', 'reference' => null, 'response' => [], 'error' => $error];
    }
}
