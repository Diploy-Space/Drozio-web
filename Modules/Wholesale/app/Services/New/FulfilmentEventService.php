<?php

namespace Modules\Wholesale\app\Services\New;

use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Modules\Wholesale\app\Models\FulfilmentEvent;

class FulfilmentEventService
{
    public const ACTOR_SELLER = 'seller';

    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_ADMIN = 'admin';

    public const ACTOR_SYSTEM = 'system';

    public function __construct(private readonly FulfilmentEvent $fulfilmentEvent) {}

    public function record(Model $fulfilment, string $type, ?string $status, string $actorType, ?int $actorId, ?string $note = null, array $meta = []): Model
    {
        return $this->fulfilmentEvent->newQuery()->create([
            'fulfilment_id' => $fulfilment->id,
            'order_id' => $fulfilment->order_id,
            'type' => $type,
            'status' => $status,
            'actor_type' => $actorType,
            'actor_id' => $actorId,
            'note' => $note,
            'meta' => $meta ?: null,
        ]);
    }

    public function getList(int $fulfilmentId): Collection
    {
        return $this->fulfilmentEvent->newQuery()->where('fulfilment_id', $fulfilmentId)->orderBy('id')->get();
    }
}
