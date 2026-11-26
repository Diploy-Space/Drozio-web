<?php

namespace Tests\Feature\Platform;

use App\Models\IdempotencyKey;
use App\Services\New\Platform\IdempotencyService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Tests\TestCase;

class IdempotencyServiceTest extends TestCase
{
    use DatabaseTransactions;

    private function service(): IdempotencyService
    {
        return new IdempotencyService(new IdempotencyKey());
    }

    public function test_the_first_request_starts_and_the_same_request_replays_after_completion(): void
    {
        $service = $this->service();
        $hash = $service->hashRequest('POST', 'api/v6/x', '{"a":1}');

        [$state, $record] = $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $hash);
        $this->assertSame(IdempotencyService::STATE_NEW, $state);

        [$state] = $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $hash);
        $this->assertSame(IdempotencyService::STATE_IN_PROGRESS, $state);

        $service->complete($record, 201, '{"ok":true}');

        [$state, $replayed] = $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $hash);
        $this->assertSame(IdempotencyService::STATE_REPLAY, $state);
        $this->assertSame(201, $replayed->response_status);
        $this->assertSame('{"ok":true}', $replayed->response_body);
    }

    public function test_the_same_key_with_a_different_body_is_a_mismatch(): void
    {
        $service = $this->service();

        $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $service->hashRequest('POST', 'api/v6/x', '{"a":1}'));
        [$state] = $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $service->hashRequest('POST', 'api/v6/x', '{"a":2}'));

        $this->assertSame(IdempotencyService::STATE_MISMATCH, $state);
    }

    public function test_keys_are_scoped_per_actor(): void
    {
        $service = $this->service();
        $hash = $service->hashRequest('POST', 'api/v6/x', '{}');

        $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $hash);
        [$state] = $service->begin('seller:2', 'key-12345678', 'POST', 'api/v6/x', $hash);

        $this->assertSame(IdempotencyService::STATE_NEW, $state);
    }

    public function test_a_released_key_can_be_used_again(): void
    {
        $service = $this->service();
        $hash = $service->hashRequest('POST', 'api/v6/x', '{}');

        [, $record] = $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $hash);
        $service->release($record);
        [$state] = $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $hash);

        $this->assertSame(IdempotencyService::STATE_NEW, $state);
    }

    public function test_expired_keys_are_deleted(): void
    {
        $service = $this->service();
        $hash = $service->hashRequest('POST', 'api/v6/x', '{}');

        [, $record] = $service->begin('seller:1', 'key-12345678', 'POST', 'api/v6/x', $hash);
        $record->update(['expires_at' => now()->subMinute()]);

        $this->assertSame(1, $service->deleteExpired());
    }
}
