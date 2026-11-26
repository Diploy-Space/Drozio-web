<?php

namespace App\Services\New;

use App\Models\Order;
use App\Models\OrderExpectedDeliveryHistory;
use App\Models\OrderStatusHistory;
use App\Models\QuickOrderEvent;
use App\Services\BaseService;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Schema;
use Modules\Courier\app\Models\CourierShipment;

class OrderEventService extends BaseService
{
    public const ACTOR_CUSTOMER = 'customer';

    public const ACTOR_VENDOR = 'vendor';

    public const ACTOR_DELIVERY_MAN = 'delivery_man';

    private const INTERNAL_TYPES = ['rider_offered', 'rider_released', 'delivery_failed'];

    private const STATUS_LABELS = [
        'pending' => 'Order pending',
        'confirmed' => 'Order confirmed',
        'processing' => 'Order is being prepared',
        'out_for_delivery' => 'Out for delivery',
        'delivered' => 'Order delivered',
        'canceled' => 'Order cancelled',
        'returned' => 'Order returned',
        'failed' => 'Delivery failed',
    ];

    private const TYPE_LABELS = [
        'order_placed' => 'Order placed',
        'delivery_rescheduled' => 'Delivery rescheduled',
        'order_accepted' => 'Store accepted your order',
        'order_ready' => 'Order is ready for pickup',
        'order_dispatched' => 'Order picked up by the rider',
        'order_delivered' => 'Order delivered',
        'order_cancelled' => 'Order cancelled',
        'order_rejected' => 'Store could not accept your order',
        'rider_assigned' => 'Rider assigned',
        'rider_arrived_pickup' => 'Rider arrived at the store',
        'delivery_failed' => 'Delivery attempt failed',
    ];

    public function __construct(Order $order)
    {
        parent::__construct($order);
    }

    public function findAuthorizedOrder(int $orderId, string $actorType, int $actorId): ?Model
    {
        $query = $this->query()->where('id', $orderId);

        return match ($actorType) {
            self::ACTOR_CUSTOMER => $query->where('customer_id', (string) $actorId)->where('is_guest', 0)->first(),
            self::ACTOR_VENDOR => $query->where('seller_id', $actorId)->where('seller_is', 'seller')->first(),
            self::ACTOR_DELIVERY_MAN => $query->where('delivery_man_id', $actorId)->first(),
            default => null,
        };
    }

    public function getTimeline(Model $order, string $actorType): Collection
    {
        $events = collect([$this->placedEvent($order)])
            ->merge($this->statusEvents($order))
            ->merge($this->rescheduleEvents($order))
            ->merge($this->quickEvents($order))
            ->merge($this->shipmentEvents($order));

        if ($actorType === self::ACTOR_CUSTOMER) {
            $events = $events->reject(fn (array $event) => in_array($event['type'], self::INTERNAL_TYPES, true))
                ->map(fn (array $event) => $event['source'] === 'quick' ? [...$event, 'note' => null] : $event);
        }

        return $events
            ->sortBy([['occurred_at', 'asc'], ['sort_key', 'asc']])
            ->map(fn (array $event) => collect($event)->except('sort_key')->all())
            ->values();
    }

    private function placedEvent(Model $order): array
    {
        return $this->event('order:'.$order->id, 'order_placed', null, 'customer', null, $order->created_at, 'order', 0);
    }

    private function statusEvents(Model $order): Collection
    {
        return OrderStatusHistory::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(fn (OrderStatusHistory $history) => $this->event(
                'status:'.$history->id,
                'status_changed',
                $history->status,
                $this->normalizeActor($history->user_type),
                $history->cause,
                $history->created_at,
                'order_status',
                $history->id,
            ));
    }

    private function rescheduleEvents(Model $order): Collection
    {
        return OrderExpectedDeliveryHistory::query()
            ->where('order_id', $order->id)
            ->orderBy('id')
            ->get()
            ->map(fn (OrderExpectedDeliveryHistory $history) => $this->event(
                'reschedule:'.$history->id,
                'delivery_rescheduled',
                null,
                $this->normalizeActor($history->user_type),
                $history->cause,
                $history->created_at,
                'delivery_schedule',
                $history->id,
                ['expected_delivery_date' => $history->expected_delivery_date],
            ));
    }

    private function quickEvents(Model $order): Collection
    {
        if (! Schema::hasTable('drojio_quick_order_events')) {
            return collect();
        }

        return QuickOrderEvent::query()
            ->where('order_id', $order->id)
            ->where('event_type', '!=', 'order_placed')
            ->orderBy('id')
            ->get()
            ->map(fn (QuickOrderEvent $event) => $this->event(
                'quick:'.$event->id,
                $event->event_type,
                null,
                $this->normalizeActor($event->actor_type),
                $event->note,
                $event->created_at,
                'quick',
                $event->id,
            ));
    }

    private function shipmentEvents(Model $order): Collection
    {
        if (! class_exists(CourierShipment::class) || ! Schema::hasTable('courier_tracking_events')) {
            return collect();
        }

        return CourierShipment::query()
            ->where('host_order_reference', (string) $order->id)
            ->with('trackingEvents')
            ->get()
            ->flatMap(fn ($shipment) => $shipment->trackingEvents->map(fn ($tracking) => $this->event(
                'shipment:'.$tracking->id,
                'shipment_update',
                $this->statusValue($tracking->status),
                'system',
                $tracking->description,
                $tracking->occurred_at ?? $tracking->created_at,
                'shipment',
                $tracking->id,
                ['location' => $tracking->location, 'provider' => $shipment->provider],
            )));
    }

    private function event(string $id, string $type, ?string $status, string $actor, ?string $note, mixed $occurredAt, string $source, int $sortKey, array $meta = []): array
    {
        return [
            'id' => $id,
            'type' => $type,
            'status' => $status,
            'label' => $this->label($type, $status),
            'actor' => $actor,
            'note' => $note,
            'meta' => $meta === [] ? null : $meta,
            'occurred_at' => $occurredAt?->toIso8601String(),
            'source' => $source,
            'sort_key' => $sortKey,
        ];
    }

    private function label(string $type, ?string $status): string
    {
        $key = $type === 'status_changed' || $type === 'shipment_update'
            ? (self::STATUS_LABELS[$status] ?? ucwords(str_replace('_', ' ', (string) $status)))
            : (self::TYPE_LABELS[$type] ?? ucwords(str_replace('_', ' ', $type)));

        return translate($key);
    }

    private function statusValue(mixed $status): ?string
    {
        return $status instanceof \BackedEnum ? (string) $status->value : ($status === null ? null : (string) $status);
    }

    private function normalizeActor(?string $actor): string
    {
        return match ($actor) {
            'customer', 'user' => 'customer',
            'seller', 'vendor' => 'vendor',
            'delivery_man', 'delivery man', 'deliveryman', 'rider' => 'delivery_man',
            'admin' => 'admin',
            default => 'system',
        };
    }
}
