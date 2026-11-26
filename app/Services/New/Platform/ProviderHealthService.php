<?php

namespace App\Services\New\Platform;

use Illuminate\Support\Carbon;

class ProviderHealthService
{
    public const STATUS_HEALTHY = 'healthy';

    public const STATUS_DEGRADED = 'degraded';

    public const STATUS_IDLE = 'idle';

    public function __construct(private readonly WebhookEventService $webhookEventService) {}

    public function getList(): array
    {
        $stats = $this->webhookEventService->getProviderStats();
        $providers = array_unique([...array_keys((array) config('drojio.providers', [])), ...array_keys($stats)]);

        return array_map(function (string $provider) use ($stats): array {
            $row = $stats[$provider] ?? null;
            $total = (int) ($row->total ?? 0);
            $failed = (int) ($row->failed ?? 0);
            $invalid = (int) ($row->invalid_signature ?? 0);

            return [
                'provider' => $provider,
                'label' => config("drojio.providers.{$provider}", $provider),
                'events_24h' => $total,
                'failed_24h' => $failed,
                'invalid_signature_24h' => $invalid,
                'last_received_at' => ($row->last_received_at ?? null) ? Carbon::parse($row->last_received_at) : null,
                'status' => match (true) {
                    $total === 0 => self::STATUS_IDLE,
                    $failed > 0 || $invalid > 0 => self::STATUS_DEGRADED,
                    default => self::STATUS_HEALTHY,
                },
            ];
        }, $providers);
    }
}
