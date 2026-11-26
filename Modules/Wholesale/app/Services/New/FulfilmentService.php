<?php

namespace Modules\Wholesale\app\Services\New;

use App\Services\BaseService;
use App\Services\New\OrderService as CoreOrderService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Wholesale\app\Models\Fulfilment;
use Symfony\Component\HttpFoundation\StreamedResponse;

class FulfilmentService extends BaseService
{
    public const REASON_ORDER_NOT_READY = 'order_not_ready_for_fulfilment';

    public const REASON_METHOD_DISABLED = 'fulfilment_method_disabled';

    public const REASON_ALREADY_DISPATCHED = 'fulfilment_already_dispatched';

    public const REASON_WRONG_METHOD = 'fulfilment_method_mismatch';

    public const REASON_UNKNOWN_TRANSPORTER = 'transporter_not_available';

    public const REASON_SHIPROCKET_FAILED = 'shiprocket_request_failed';

    public const ELIGIBLE_ORDER_STATUSES = [CoreOrderService::STATUS_CONFIRMED, CoreOrderService::STATUS_PROCESSING];

    public const COURIER_STATUS_MAP = [
        'picked_up' => Fulfilment::STATUS_IN_TRANSIT,
        'in_transit' => Fulfilment::STATUS_IN_TRANSIT,
        'at_hub' => Fulfilment::STATUS_IN_TRANSIT,
        'out_for_delivery' => Fulfilment::STATUS_IN_TRANSIT,
        'delivered' => Fulfilment::STATUS_DELIVERED,
        'cancelled' => Fulfilment::STATUS_CANCELLED,
    ];

    private const DOCUMENT_DISK = 'local';

    public function __construct(
        Fulfilment $fulfilment,
        private readonly OrderService $orderService,
        private readonly SettingsService $settings,
        private readonly TransporterService $transporterService,
        private readonly FulfilmentEventService $eventService,
        private readonly ShiprocketGateway $shiprocket,
    ) {
        parent::__construct($fulfilment);
    }

    public function getList(?string $searchValue = null, int $dataLimit = 25, ?int $page = null, array $filters = []): LengthAwarePaginator
    {
        $query = $this->query()
            ->with('order')
            ->when($searchValue, fn (Builder $builder) => $builder->where(fn (Builder $inner) => $inner
                ->where('order_id', 'like', "%{$searchValue}%")
                ->orWhere('lr_number', 'like', "%{$searchValue}%")
                ->orWhere('awb_number', 'like', "%{$searchValue}%")))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $query->paginate(perPage: $dataLimit, page: $page)->appends($this->listQueryString($searchValue, null, $filters));
    }

    public function find(mixed $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function findBy(array $params, array $relations = []): ?Model
    {
        $query = $this->query()->with($relations);

        $this->applyFilters($query, $params);

        return $query->first();
    }

    public function lockByOrder(int $orderId): ?Model
    {
        return $this->query()->where('order_id', $orderId)->lockForUpdate()->first();
    }

    public function createFor(int $orderId, int $sellerId, string $method): Model
    {
        return $this->query()->create(['order_id' => $orderId, 'seller_id' => $sellerId, 'method' => $method]);
    }

    public function findOrderForSeller(int $orderId, int $sellerId): ?Model
    {
        return $this->orderService->findForSeller($orderId, $sellerId);
    }

    public function findOrderForCustomer(int $orderId, int $customerId): ?Model
    {
        return $this->orderService->findForCustomerOwner($orderId, $customerId, false);
    }

    public function getOptions(Model $order): array
    {
        $ready = $this->isOrderReady($order);
        $fulfilment = $this->findBy(['order_id' => $order->id]);

        return [
            'order_ready' => $ready,
            'selected_method' => $fulfilment?->method,
            'status' => $fulfilment?->status,
            'methods' => collect(Fulfilment::METHODS)->map(fn (string $method) => [
                'method' => $method,
                'enabled' => $this->settings->isMethodEnabled($method),
                'available' => $ready && $this->settings->isMethodEnabled($method) && $this->isMethodAvailable($method),
            ])->all(),
        ];
    }

    public function isOrderReady(Model $order): bool
    {
        return in_array($order->order_status, self::ELIGIBLE_ORDER_STATUSES, true);
    }

    public function select(Model $order, int $sellerId, string $method): array
    {
        $gate = $this->gate($order, $method);

        if ($gate !== null) {
            return ['status' => false, 'reason' => $gate];
        }

        return DB::transaction(function () use ($order, $sellerId, $method): array {
            $fulfilment = $this->lockByOrder($order->id);

            if ($fulfilment !== null && $fulfilment->status !== Fulfilment::STATUS_PENDING) {
                return ['status' => false, 'reason' => self::REASON_ALREADY_DISPATCHED];
            }

            $fulfilment ??= $this->createFor($order->id, $sellerId, $method);
            $fulfilment->update(['method' => $method]);

            $this->eventService->record($fulfilment, 'method_selected', $fulfilment->status, FulfilmentEventService::ACTOR_SELLER, $sellerId, null, ['method' => $method]);

            return ['status' => true, 'fulfilment' => $fulfilment->refresh()];
        });
    }

    public function dispatchLocal(Model $order, int $sellerId, array $data, ?UploadedFile $document = null): array
    {
        $gate = $this->gate($order, Fulfilment::METHOD_LOCAL_TRANSPORT);

        if ($gate !== null) {
            return ['status' => false, 'reason' => $gate];
        }

        $transporterName = $data['transporter_name'] ?? null;

        if (! empty($data['transporter_id'])) {
            $transporter = $this->transporterService->findAvailableForSeller((int) $data['transporter_id'], $sellerId);

            if ($transporter === null) {
                return ['status' => false, 'reason' => self::REASON_UNKNOWN_TRANSPORTER];
            }

            $transporterName = $transporter->name;
        }

        return DB::transaction(function () use ($order, $sellerId, $data, $document, $transporterName): array {
            $fulfilment = $this->lockByOrder($order->id);

            if ($fulfilment !== null && $fulfilment->status !== Fulfilment::STATUS_PENDING) {
                return ['status' => false, 'reason' => self::REASON_ALREADY_DISPATCHED];
            }

            $fulfilment ??= $this->createFor($order->id, $sellerId, Fulfilment::METHOD_LOCAL_TRANSPORT);

            $fulfilment->update([
                'method' => Fulfilment::METHOD_LOCAL_TRANSPORT,
                'status' => Fulfilment::STATUS_DISPATCHED,
                'transporter_id' => $data['transporter_id'] ?? null,
                'transporter_name' => $transporterName,
                'driver_name' => $data['driver_name'],
                'driver_phone' => $data['driver_phone'],
                'vehicle_number' => strtoupper($data['vehicle_number']),
                'lr_number' => $data['lr_number'],
                'dispatch_date' => $data['dispatch_date'],
                'expected_delivery_date' => $data['expected_delivery_date'],
                'transport_charges' => $data['transport_charges'] ?? 0,
                'dispatch_document_path' => $document === null ? null : Storage::disk(self::DOCUMENT_DISK)->putFile("wholesale/dispatch/{$order->id}", $document),
                'dispatched_at' => now(),
            ]);

            $this->orderService->updateWhere(['id' => $order->id], [
                'order_status' => CoreOrderService::STATUS_OUT_FOR_DELIVERY,
                'expected_delivery_date' => $data['expected_delivery_date'],
            ]);

            $this->eventService->record($fulfilment, 'dispatched', Fulfilment::STATUS_DISPATCHED, FulfilmentEventService::ACTOR_SELLER, $sellerId, null, [
                'lr_number' => $data['lr_number'],
                'vehicle_number' => strtoupper($data['vehicle_number']),
            ]);

            return ['status' => true, 'fulfilment' => $fulfilment->refresh()];
        });
    }

    public function quoteShiprocket(Model $order, array $input): array
    {
        $gate = $this->gate($order, Fulfilment::METHOD_SHIPROCKET);

        if ($gate !== null) {
            return ['status' => false, 'reason' => $gate];
        }

        $quote = $this->shiprocket->quote($order, $input);

        return $quote === null ? ['status' => false, 'reason' => self::REASON_SHIPROCKET_FAILED] : ['status' => true, 'quote' => $quote];
    }

    public function bookShiprocket(Model $order, int $sellerId, array $input): array
    {
        $gate = $this->gate($order, Fulfilment::METHOD_SHIPROCKET);

        if ($gate !== null) {
            return ['status' => false, 'reason' => $gate];
        }

        return DB::transaction(function () use ($order, $sellerId, $input): array {
            $fulfilment = $this->lockByOrder($order->id);

            if ($fulfilment !== null && $fulfilment->status !== Fulfilment::STATUS_PENDING) {
                return ['status' => false, 'reason' => self::REASON_ALREADY_DISPATCHED];
            }

            $booking = $this->shiprocket->book($order, $input);

            if ($booking === null) {
                return ['status' => false, 'reason' => self::REASON_SHIPROCKET_FAILED];
            }

            $fulfilment ??= $this->createFor($order->id, $sellerId, Fulfilment::METHOD_SHIPROCKET);
            $fulfilment->update([
                'method' => Fulfilment::METHOD_SHIPROCKET,
                'status' => Fulfilment::STATUS_DISPATCHED,
                'provider' => ShiprocketGateway::PROVIDER,
                'provider_reference' => $booking['consignment_id'],
                'awb_number' => $booking['awb'],
                'courier_name' => $booking['courier_name'],
                'tracking_url' => ShiprocketGateway::TRACKING_URL.$booking['awb'],
                'transport_charges' => $booking['fee'] ?? 0,
                'dispatched_at' => now(),
            ]);

            $this->orderService->updateWhere(['id' => $order->id], ['order_status' => CoreOrderService::STATUS_PROCESSING]);
            $this->eventService->record($fulfilment, 'shiprocket_booked', Fulfilment::STATUS_DISPATCHED, FulfilmentEventService::ACTOR_SELLER, $sellerId, null, ['awb' => $booking['awb'], 'courier' => $booking['courier_name']]);

            return ['status' => true, 'fulfilment' => $fulfilment->refresh()];
        });
    }

    public function syncCourierStatus(string $awb, string $courierStatus): bool
    {
        $fulfilment = $this->findBy(['provider' => ShiprocketGateway::PROVIDER, 'awb_number' => $awb]);
        $target = self::COURIER_STATUS_MAP[$courierStatus] ?? null;

        if ($fulfilment === null || $target === null || $fulfilment->status === $target || in_array($fulfilment->status, [Fulfilment::STATUS_DELIVERED, Fulfilment::STATUS_CANCELLED], true)) {
            return false;
        }

        $this->advance($fulfilment, $target, FulfilmentEventService::ACTOR_SYSTEM, null, $courierStatus);

        $orderStatus = match ($target) {
            Fulfilment::STATUS_IN_TRANSIT => CoreOrderService::STATUS_OUT_FOR_DELIVERY,
            Fulfilment::STATUS_DELIVERED => CoreOrderService::STATUS_DELIVERED,
            default => null,
        };

        if ($orderStatus !== null) {
            $this->orderService->updateWhere(['id' => $fulfilment->order_id], ['order_status' => $orderStatus]);
        }

        return true;
    }

    public function advance(Model $fulfilment, string $status, string $actorType, ?int $actorId, ?string $note = null): Model
    {
        $changes = ['status' => $status];

        if ($status === Fulfilment::STATUS_DELIVERED) {
            $changes['delivered_at'] = now();
        }

        $fulfilment->update($changes);
        $this->eventService->record($fulfilment, 'status_changed', $status, $actorType, $actorId, $note);

        return $fulfilment->refresh();
    }

    public function streamDispatchDocument(Model $fulfilment): ?StreamedResponse
    {
        $path = $fulfilment->getRawOriginal('dispatch_document_path');

        if ($path === null || ! Storage::disk(self::DOCUMENT_DISK)->exists($path)) {
            return null;
        }

        return Storage::disk(self::DOCUMENT_DISK)->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    public function getTimeline(Model $fulfilment): array
    {
        return $this->eventService->getList($fulfilment->id)->map(fn ($event) => [
            'type' => $event->type,
            'status' => $event->status,
            'actor' => $event->actor_type,
            'note' => $event->note,
            'occurred_at' => $event->created_at?->toIso8601String(),
        ])->all();
    }

    private function gate(Model $order, string $method): ?string
    {
        if (! $this->isOrderReady($order)) {
            return self::REASON_ORDER_NOT_READY;
        }

        if (! $this->settings->isMethodEnabled($method) || ! $this->isMethodAvailable($method)) {
            return self::REASON_METHOD_DISABLED;
        }

        return null;
    }

    private function isMethodAvailable(string $method): bool
    {
        return $method !== Fulfilment::METHOD_SHIPROCKET || $this->shiprocket->isAvailable();
    }
}
