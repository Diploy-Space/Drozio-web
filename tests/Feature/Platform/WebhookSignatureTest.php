<?php

namespace Tests\Feature\Platform;

use App\Models\WebhookEvent;
use App\Services\New\Platform\WebhookEventService;
use Tests\TestCase;

class WebhookSignatureTest extends TestCase
{
    private function service(): WebhookEventService
    {
        return new WebhookEventService(new WebhookEvent());
    }

    public function test_a_correct_signature_is_accepted(): void
    {
        $payload = '{"event":"shipment.delivered"}';

        $this->assertTrue($this->service()->verifyHmacSignature($payload, hash_hmac('sha256', $payload, 'secret'), 'secret'));
    }

    public function test_a_tampered_payload_is_rejected(): void
    {
        $signature = hash_hmac('sha256', '{"event":"a"}', 'secret');

        $this->assertFalse($this->service()->verifyHmacSignature('{"event":"b"}', $signature, 'secret'));
    }

    public function test_a_wrong_secret_is_rejected(): void
    {
        $payload = '{"event":"a"}';

        $this->assertFalse($this->service()->verifyHmacSignature($payload, hash_hmac('sha256', $payload, 'other'), 'secret'));
    }

    public function test_missing_signature_or_secret_is_rejected(): void
    {
        $this->assertFalse($this->service()->verifyHmacSignature('x', null, 'secret'));
        $this->assertFalse($this->service()->verifyHmacSignature('x', '', 'secret'));
        $this->assertFalse($this->service()->verifyHmacSignature('x', 'abc', ''));
    }

    public function test_an_event_with_an_invalid_signature_is_never_processed(): void
    {
        $event = new WebhookEvent(['signature_valid' => false]);
        $event->wasRecentlyCreated = true;

        $this->assertFalse($this->service()->shouldProcess($event));
    }

    public function test_a_duplicate_processed_event_is_not_processed_again(): void
    {
        $event = new WebhookEvent(['signature_valid' => true, 'status' => WebhookEvent::STATUS_PROCESSED]);

        $this->assertFalse($this->service()->shouldProcess($event));
    }

    public function test_a_failed_event_may_be_retried(): void
    {
        $event = new WebhookEvent(['signature_valid' => true, 'status' => WebhookEvent::STATUS_FAILED]);

        $this->assertTrue($this->service()->shouldProcess($event));
    }
}
