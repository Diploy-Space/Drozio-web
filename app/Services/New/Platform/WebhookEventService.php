<?php

namespace App\Services\New\Platform;

use App\Models\WebhookEvent;
use App\Services\BaseService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\UniqueConstraintViolationException;

class WebhookEventService extends BaseService
{
    public function __construct(WebhookEvent $webhookEvent)
    {
        parent::__construct($webhookEvent);
    }

    public function getList(
        ?string $searchValue = null,
        int|string $dataLimit = DEFAULT_DATA_LIMIT,
        ?int $page = null,
        array $relations = [],
        array $withCount = [],
        array $filters = [],
        ?string $sortBy = null,
    ): Collection|LengthAwarePaginator {
        $query = $this->query()
            ->with($relations)
            ->withCount($withCount)
            ->when($searchValue, fn (Builder $builder) => $builder->where(function (Builder $inner) use ($searchValue): void {
                $inner->where('event_id', 'like', "%{$searchValue}%")->orWhere('event_type', 'like', "%{$searchValue}%");
            }))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $dataLimit === 'all'
            ? $query->get()
            : $query->paginate(perPage: (int) $dataLimit, page: $page)
                ->appends($this->listQueryString($searchValue, $sortBy, $filters));
    }

    public function find(mixed $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function record(string $provider, string $eventId, ?string $eventType, array|string $payload, bool $signatureValid): WebhookEvent
    {
        $attributes = [
            'provider' => $provider,
            'event_id' => $eventId,
            'event_type' => $eventType,
            'signature_valid' => $signatureValid,
            'status' => WebhookEvent::STATUS_RECEIVED,
            'payload' => is_array($payload) ? json_encode($payload) : $payload,
            'received_at' => now(),
        ];

        try {
            return $this->query()->create($attributes);
        } catch (UniqueConstraintViolationException) {
            return $this->query()->where('provider', $provider)->where('event_id', $eventId)->firstOrFail();
        }
    }

    public function shouldProcess(WebhookEvent $event): bool
    {
        if (! $event->signature_valid) {
            return false;
        }

        return $event->wasRecentlyCreated || $event->status === WebhookEvent::STATUS_FAILED;
    }

    public function markProcessed(WebhookEvent $event): bool
    {
        return $event->update([
            'status' => WebhookEvent::STATUS_PROCESSED,
            'attempts' => $event->attempts + 1,
            'error_message' => null,
            'processed_at' => now(),
        ]);
    }

    public function markFailed(WebhookEvent $event, string $errorMessage): bool
    {
        return $event->update([
            'status' => WebhookEvent::STATUS_FAILED,
            'attempts' => $event->attempts + 1,
            'error_message' => mb_substr($errorMessage, 0, 2000),
        ]);
    }

    public function markIgnored(WebhookEvent $event): bool
    {
        return $event->update([
            'status' => WebhookEvent::STATUS_IGNORED,
            'processed_at' => now(),
        ]);
    }

    public function verifyHmacSignature(string $payload, ?string $signature, string $secret, string $algorithm = 'sha256'): bool
    {
        if ($signature === null || $signature === '' || $secret === '') {
            return false;
        }

        return hash_equals(hash_hmac($algorithm, $payload, $secret), strtolower(trim($signature)));
    }

    public function getProviderStats(): array
    {
        return $this->query()
            ->selectRaw('provider, count(*) as total, sum(status = ?) as failed, sum(signature_valid = 0) as invalid_signature, max(received_at) as last_received_at', [WebhookEvent::STATUS_FAILED])
            ->where('received_at', '>=', now()->subDay())
            ->groupBy('provider')
            ->get()
            ->keyBy('provider')
            ->all();
    }
}
