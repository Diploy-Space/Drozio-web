<?php

namespace Modules\Wholesale\app\Services\New;

use App\Services\BaseService;
use App\Services\New\OrderService as CoreOrderService;
use App\Services\New\Platform\AuditLogService;
use Illuminate\Contracts\Pagination\LengthAwarePaginator;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Wholesale\app\Models\PaymentEvidence;
use Symfony\Component\HttpFoundation\StreamedResponse;

class PaymentService extends BaseService
{
    public const REASON_ORDER_CLOSED = 'order_not_payable';

    public const REASON_FULLY_PAID = 'order_already_paid';

    public const REASON_EXCEEDS_BALANCE = 'amount_exceeds_balance';

    public const REASON_DUPLICATE_UTR = 'utr_already_used';

    public const REASON_ALREADY_REVIEWED = 'evidence_already_reviewed';

    public const REASON_NOT_FOUND = 'evidence_not_found';

    private const CLOSED_STATUSES = [CoreOrderService::STATUS_CANCELED, CoreOrderService::STATUS_FAILED, CoreOrderService::STATUS_RETURNED];

    private const DISK = 'local';

    public function __construct(
        PaymentEvidence $paymentEvidence,
        private readonly OrderService $orderService,
        private readonly SettingsService $settings,
        private readonly AuditLogService $auditLogService,
    ) {
        parent::__construct($paymentEvidence);
    }

    public function getList(?string $searchValue = null, int $dataLimit = 25, ?int $page = null, array $filters = []): LengthAwarePaginator
    {
        $query = $this->query()
            ->with('order')
            ->when($searchValue, fn (Builder $builder) => $builder->where(fn (Builder $inner) => $inner
                ->where('utr_reference', 'like', "%{$searchValue}%")
                ->orWhere('order_id', 'like', "%{$searchValue}%")))
            ->latest('id');

        $this->applyFilters($query, $filters);

        return $query->paginate(perPage: $dataLimit, page: $page)->appends($this->listQueryString($searchValue, null, $filters));
    }

    public function find(mixed $id, array $relations = []): ?Model
    {
        return $this->query()->with($relations)->find($id);
    }

    public function getForOrder(int $orderId): Collection
    {
        return $this->query()->where('order_id', $orderId)->latest('id')->get();
    }

    public function getPlan(Model $order): array
    {
        $total = round((float) $order->order_amount, 2);
        $paid = round((float) $order->paid_amount, 2);
        $balance = max(0.0, round($total - $paid, 2));
        $pending = round((float) $this->query()->where(['order_id' => $order->id, 'status' => PaymentEvidence::STATUS_PENDING])->sum('amount'), 2);
        $advancePercent = (float) $this->settings->value('advance_percent');
        $advanceRequired = round($total * $advancePercent / 100, 2);

        return [
            'order_id' => $order->id,
            'order_amount' => $total,
            'paid_amount' => $paid,
            'remaining_balance' => $balance,
            'pending_verification_amount' => $pending,
            'submittable_amount' => max(0.0, round($balance - $pending, 2)),
            'advance_percent' => $advancePercent,
            'advance_required' => $advanceRequired,
            'advance_due' => max(0.0, round($advanceRequired - $paid, 2)),
            'payment_status' => $order->payment_status,
        ];
    }

    public function submit(Model $order, int $customerId, array $data, UploadedFile $receipt): array
    {
        return DB::transaction(function () use ($order, $customerId, $data, $receipt): array {
            $locked = $this->orderService->lockById($order->id);

            if (in_array($locked->order_status, self::CLOSED_STATUSES, true)) {
                return ['status' => false, 'reason' => self::REASON_ORDER_CLOSED];
            }

            $plan = $this->getPlan($locked);

            if ($plan['remaining_balance'] <= 0) {
                return ['status' => false, 'reason' => self::REASON_FULLY_PAID];
            }

            if (round((float) $data['amount'], 2) > $plan['submittable_amount']) {
                return ['status' => false, 'reason' => self::REASON_EXCEEDS_BALANCE];
            }

            $utr = strtoupper(trim($data['utr_reference']));

            if ($this->query()->where('utr_reference', $utr)->where('status', '!=', PaymentEvidence::STATUS_REJECTED)->exists()) {
                return ['status' => false, 'reason' => self::REASON_DUPLICATE_UTR];
            }

            $evidence = $this->query()->create([
                'order_id' => $locked->id,
                'customer_id' => $customerId,
                'amount' => round((float) $data['amount'], 2),
                'utr_reference' => $utr,
                'payment_date' => $data['payment_date'],
                'note' => $data['note'] ?? null,
                'receipt_path' => Storage::disk(self::DISK)->putFile("wholesale/receipts/{$locked->id}", $receipt),
            ]);

            return ['status' => true, 'evidence' => $evidence];
        });
    }

    public function approve(int $id, float $approvedAmount, int $adminId, array $context = []): array
    {
        return $this->review($id, $adminId, $context, 'wholesale_payment.approved', function (Model $evidence, Model $order) use ($approvedAmount): array {
            $amount = round($approvedAmount, 2);
            $balance = round((float) $order->order_amount - (float) $order->paid_amount, 2);

            if ($amount > (float) $evidence->amount || $amount > $balance) {
                return ['reason' => self::REASON_EXCEEDS_BALANCE];
            }

            $paid = round((float) $order->paid_amount + $amount, 2);
            $this->orderService->updateWhere(['id' => $order->id], [
                'paid_amount' => $paid,
                'payment_status' => $paid >= round((float) $order->order_amount, 2) ? CoreOrderService::PAYMENT_STATUS_PAID : CoreOrderService::PAYMENT_STATUS_UNPAID,
            ]);

            return ['changes' => ['status' => PaymentEvidence::STATUS_APPROVED, 'approved_amount' => $amount]];
        });
    }

    public function reject(int $id, string $reason, int $adminId, array $context = []): array
    {
        return $this->review($id, $adminId, $context, 'wholesale_payment.rejected', fn (): array => [
            'changes' => ['status' => PaymentEvidence::STATUS_REJECTED, 'rejection_reason' => $reason],
        ]);
    }

    public function streamReceipt(Model $evidence): ?StreamedResponse
    {
        $path = $evidence->getRawOriginal('receipt_path');

        if (! Storage::disk(self::DISK)->exists($path)) {
            return null;
        }

        return Storage::disk(self::DISK)->response($path, null, ['Cache-Control' => 'private, no-store']);
    }

    private function review(int $id, int $adminId, array $context, string $action, callable $decide): array
    {
        return DB::transaction(function () use ($id, $adminId, $context, $action, $decide): array {
            $evidence = $this->query()->whereKey($id)->lockForUpdate()->first();

            if ($evidence === null) {
                return ['status' => false, 'reason' => self::REASON_NOT_FOUND];
            }

            if ($evidence->status !== PaymentEvidence::STATUS_PENDING) {
                return ['status' => false, 'reason' => self::REASON_ALREADY_REVIEWED];
            }

            $order = $this->orderService->lockById($evidence->order_id);

            if ($order === null) {
                return ['status' => false, 'reason' => self::REASON_ORDER_CLOSED];
            }

            $decision = $decide($evidence, $order);

            if (isset($decision['reason'])) {
                return ['status' => false, 'reason' => $decision['reason']];
            }

            $evidence->update($decision['changes'] + ['reviewed_by_admin_id' => $adminId, 'reviewed_at' => now()]);

            $this->auditLogService->record(
                action: $action,
                actorType: AuditLogService::ACTOR_ADMIN,
                actorId: $adminId,
                subject: $evidence,
                newValues: $decision['changes'] + ['order_id' => $evidence->order_id, 'utr_reference' => $evidence->utr_reference],
                ipAddress: $context['ip'] ?? null,
                userAgent: $context['user_agent'] ?? null,
            );

            return ['status' => true, 'evidence' => $evidence->refresh()];
        });
    }
}
