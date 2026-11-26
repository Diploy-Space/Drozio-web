<?php

namespace Modules\Wholesale\app\Services\New;

use App\Services\BaseService;
use App\Services\New\OrderDetailService;
use App\Services\New\Platform\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Wholesale\app\Models\Fulfilment;
use Modules\Wholesale\app\Models\Grn;
use Modules\Wholesale\app\Models\GrnAttachment;
use Modules\Wholesale\app\Models\GrnDispute;
use Symfony\Component\HttpFoundation\StreamedResponse;

class GrnService extends BaseService
{
    public const REASON_NOT_DISPATCHED = 'order_not_dispatched';

    public const REASON_UNKNOWN_LINE = 'order_line_not_found';

    public const REASON_OVER_ORDERED = 'quantity_exceeds_ordered';

    public const REASON_DUPLICATE_LINE = 'order_line_repeated';

    public const REASON_WRONG_STATE = 'grn_wrong_state';

    public const REASON_DISPUTE_OPEN = 'grn_dispute_already_open';

    private const RECEIVABLE_STATUSES = [Fulfilment::STATUS_DISPATCHED, Fulfilment::STATUS_IN_TRANSIT, Fulfilment::STATUS_DELIVERED, Fulfilment::STATUS_PICKED_UP];

    private const DISK = 'local';

    public function __construct(
        Grn $grn,
        private readonly OrderService $orderService,
        private readonly OrderDetailService $orderDetailService,
        private readonly FulfilmentService $fulfilmentService,
        private readonly GrnAttachment $attachment,
        private readonly GrnDispute $dispute,
        private readonly AuditLogService $auditLogService,
    ) {
        parent::__construct($grn);
    }

    public function getList(?string $searchValue = null, int $dataLimit = 25, ?int $page = null, array $filters = []): LengthAwarePaginator
    {
        $query = $this->query()
            ->with(['items', 'disputes'])
            ->when($searchValue, fn (Builder $builder) => $builder->where(fn (Builder $inner) => $inner
                ->where('grn_number', 'like', "%{$searchValue}%")
                ->orWhere('order_id', 'like', "%{$searchValue}%")))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $query->paginate(perPage: $dataLimit, page: $page)->appends($this->listQueryString($searchValue, null, $filters));
    }

    public function getForOrder(int $orderId): Collection
    {
        return $this->query()->with(['items', 'attachments', 'disputes'])->where('order_id', $orderId)->latest('id')->get();
    }

    public function find(mixed $id, array $relations = ['items', 'attachments', 'disputes']): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function create(Model $order, int $customerId, array $data, array $files = []): array
    {
        $fulfilment = $this->fulfilmentService->findBy(['order_id' => $order->id]);

        if ($fulfilment === null || ! in_array($fulfilment->status, self::RECEIVABLE_STATUSES, true)) {
            return ['status' => false, 'reason' => self::REASON_NOT_DISPATCHED];
        }

        return DB::transaction(function () use ($order, $customerId, $data, $files): array {
            $this->orderService->lockById($order->id);

            $lines = $this->orderDetailService->getList(dataLimit: 'all', filters: ['order_id' => $order->id])->keyBy('id');
            $dispatchedSoFar = $this->dispatchedQuantities($order->id);
            $seen = [];

            foreach ($data['items'] as $item) {
                $detailId = (int) $item['order_detail_id'];

                if (! $lines->has($detailId)) {
                    return ['status' => false, 'reason' => self::REASON_UNKNOWN_LINE];
                }

                if (in_array($detailId, $seen, true)) {
                    return ['status' => false, 'reason' => self::REASON_DUPLICATE_LINE];
                }

                $seen[] = $detailId;

                if (($dispatchedSoFar[$detailId] ?? 0) + (int) $item['dispatched_qty'] > (int) $lines[$detailId]->qty) {
                    return ['status' => false, 'reason' => self::REASON_OVER_ORDERED];
                }
            }

            $grn = $this->query()->create([
                'grn_number' => 'GRN-'.now()->format('Ymd').'-'.strtoupper(bin2hex(random_bytes(4))),
                'order_id' => $order->id,
                'customer_id' => $customerId,
                'seller_id' => $order->seller_id,
                'warehouse_name' => $data['warehouse_name'] ?? null,
                'receiver_name' => $data['receiver_name'],
                'receiver_phone' => $data['receiver_phone'],
                'received_at' => $data['received_at'] ?? now(),
                'remarks' => $data['remarks'] ?? null,
            ]);

            foreach ($data['items'] as $item) {
                $grn->items()->create([
                    'order_detail_id' => (int) $item['order_detail_id'],
                    'product_id' => $lines[(int) $item['order_detail_id']]->product_id,
                    'dispatched_qty' => (int) $item['dispatched_qty'],
                    'received_qty' => (int) $item['received_qty'],
                    'accepted_qty' => (int) $item['accepted_qty'],
                    'shortage_qty' => (int) $item['dispatched_qty'] - (int) $item['received_qty'],
                    'damaged_qty' => (int) ($item['damaged_qty'] ?? 0),
                    'rejected_qty' => (int) ($item['rejected_qty'] ?? 0),
                    'remarks' => $item['remarks'] ?? null,
                ]);
            }

            foreach ($files as $file) {
                $grn->attachments()->create([
                    'path' => Storage::disk(self::DISK)->putFile("wholesale/grn/{$grn->id}", $file),
                    'original_name' => mb_substr($file->getClientOriginalName(), 0, 191),
                    'mime_type' => (string) $file->getMimeType(),
                ]);
            }

            return ['status' => true, 'grn' => $this->find($grn->id)];
        });
    }

    public function submit(Model $grn): array
    {
        $updated = $this->query()
            ->whereKey($grn->id)
            ->where('status', Grn::STATUS_DRAFT)
            ->update(['status' => Grn::STATUS_SUBMITTED, 'submitted_at' => now()]);

        return $updated === 1 ? ['status' => true, 'grn' => $this->find($grn->id)] : ['status' => false, 'reason' => self::REASON_WRONG_STATE];
    }

    public function raiseDispute(Model $grn, int $customerId, string $reason): array
    {
        return DB::transaction(function () use ($grn, $customerId, $reason): array {
            $locked = $this->query()->whereKey($grn->id)->lockForUpdate()->first();

            if ($locked->status === Grn::STATUS_DISPUTED) {
                return ['status' => false, 'reason' => self::REASON_DISPUTE_OPEN];
            }

            if (! in_array($locked->status, [Grn::STATUS_SUBMITTED, Grn::STATUS_VERIFIED], true)) {
                return ['status' => false, 'reason' => self::REASON_WRONG_STATE];
            }

            $locked->disputes()->create(['customer_id' => $customerId, 'reason' => $reason]);
            $locked->update(['status' => Grn::STATUS_DISPUTED]);

            return ['status' => true, 'grn' => $this->find($locked->id)];
        });
    }

    public function verify(int $id, int $adminId, array $data, array $context = []): array
    {
        return DB::transaction(function () use ($id, $adminId, $data, $context): array {
            $grn = $this->query()->whereKey($id)->lockForUpdate()->first();

            if ($grn === null || $grn->status !== Grn::STATUS_SUBMITTED) {
                return ['status' => false, 'reason' => self::REASON_WRONG_STATE];
            }

            $grn->update([
                'status' => Grn::STATUS_VERIFIED,
                'verified_by_admin_id' => $adminId,
                'verified_at' => now(),
                'verification_note' => $data['note'] ?? null,
                'adjustment_reference' => $data['adjustment_reference'] ?? null,
            ]);
            $this->audit('wholesale_grn.verified', $adminId, $grn, $data, $context);

            return ['status' => true, 'grn' => $this->find($id)];
        });
    }

    public function resolveDispute(int $id, int $adminId, bool $upheld, array $data, array $context = []): array
    {
        return DB::transaction(function () use ($id, $adminId, $upheld, $data, $context): array {
            $grn = $this->query()->whereKey($id)->lockForUpdate()->first();
            $dispute = $grn === null ? null : $this->dispute->newQuery()->where(['grn_id' => $id, 'status' => GrnDispute::STATUS_OPEN])->first();

            if ($dispute === null) {
                return ['status' => false, 'reason' => self::REASON_WRONG_STATE];
            }

            $dispute->update([
                'status' => $upheld ? GrnDispute::STATUS_RESOLVED : GrnDispute::STATUS_REJECTED,
                'resolution_note' => $data['note'],
                'adjustment_reference' => $upheld ? ($data['adjustment_reference'] ?? null) : null,
                'resolved_by_admin_id' => $adminId,
                'resolved_at' => now(),
            ]);
            $grn->update([
                'status' => Grn::STATUS_VERIFIED,
                'verified_by_admin_id' => $adminId,
                'verified_at' => now(),
                'adjustment_reference' => $upheld ? ($data['adjustment_reference'] ?? $grn->adjustment_reference) : $grn->adjustment_reference,
            ]);
            $this->audit($upheld ? 'wholesale_grn.dispute_upheld' : 'wholesale_grn.dispute_rejected', $adminId, $grn, $data, $context);

            return ['status' => true, 'grn' => $this->find($id)];
        });
    }

    public function streamAttachment(Model $grn, int $attachmentId): ?StreamedResponse
    {
        $attachment = $this->attachment->newQuery()->where(['id' => $attachmentId, 'grn_id' => $grn->id])->first();
        $path = $attachment?->getRawOriginal('path');

        if ($path === null || ! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return Storage::disk(self::DISK)->response($path, $attachment->original_name, ['Cache-Control' => 'private, no-store']);
    }

    private function dispatchedQuantities(int $orderId): array
    {
        return $this->query()
            ->where('order_id', $orderId)
            ->with('items')
            ->get()
            ->flatMap->items
            ->groupBy('order_detail_id')
            ->map(fn ($items) => (int) $items->sum('dispatched_qty'))
            ->all();
    }

    private function audit(string $action, int $adminId, Model $grn, array $data, array $context): void
    {
        $this->auditLogService->record(
            action: $action,
            actorType: AuditLogService::ACTOR_ADMIN,
            actorId: $adminId,
            subject: $grn,
            newValues: $data + ['grn_number' => $grn->grn_number],
            ipAddress: $context['ip'] ?? null,
            userAgent: $context['user_agent'] ?? null,
        );
    }
}
