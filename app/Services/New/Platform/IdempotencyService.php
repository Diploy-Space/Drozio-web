<?php

namespace App\Services\New\Platform;

use App\Models\IdempotencyKey;
use App\Services\BaseService;
use Illuminate\Database\UniqueConstraintViolationException;

class IdempotencyService extends BaseService
{
    public const STATE_NEW = 'new';

    public const STATE_REPLAY = 'replay';

    public const STATE_IN_PROGRESS = 'in_progress';

    public const STATE_MISMATCH = 'mismatch';

    public function __construct(IdempotencyKey $idempotencyKey)
    {
        parent::__construct($idempotencyKey);
    }

    public function hashRequest(string $method, string $path, string $body): string
    {
        return hash('sha256', strtoupper($method)."\n".$path."\n".$body);
    }

    public function begin(string $scope, string $key, string $method, string $path, string $requestHash): array
    {
        $attributes = [
            'scope' => $scope,
            'idempotency_key' => $key,
            'request_method' => strtoupper($method),
            'request_path' => mb_substr($path, 0, 255),
            'request_hash' => $requestHash,
            'status' => IdempotencyKey::STATUS_PROCESSING,
            'locked_at' => now(),
            'expires_at' => now()->addHours((int) config('drojio.idempotency_ttl_hours', 24)),
        ];

        try {
            return [self::STATE_NEW, $this->query()->create($attributes)];
        } catch (UniqueConstraintViolationException) {
            $existing = $this->query()->where('scope', $scope)->where('idempotency_key', $key)->first();

            if ($existing === null) {
                return $this->begin($scope, $key, $method, $path, $requestHash);
            }

            if ($existing->expires_at->isPast()) {
                $existing->delete();

                return $this->begin($scope, $key, $method, $path, $requestHash);
            }

            if ($existing->request_hash !== $requestHash) {
                return [self::STATE_MISMATCH, $existing];
            }

            return [
                $existing->status === IdempotencyKey::STATUS_COMPLETED ? self::STATE_REPLAY : self::STATE_IN_PROGRESS,
                $existing,
            ];
        }
    }

    public function complete(IdempotencyKey $record, int $responseStatus, string $responseBody): bool
    {
        return $record->update([
            'status' => IdempotencyKey::STATUS_COMPLETED,
            'response_status' => $responseStatus,
            'response_body' => $responseBody,
            'completed_at' => now(),
        ]);
    }

    public function release(IdempotencyKey $record): bool
    {
        return (bool) $record->delete();
    }

    public function deleteExpired(): int
    {
        return $this->query()->where('expires_at', '<', now())->delete();
    }
}
