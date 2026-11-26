<?php

namespace App\Services\New\QuickDelivery\Rider;

use App\Models\DeliveryMan;
use App\Models\QuickOrderMeta;
use App\Models\RiderAssignment;
use App\Services\New\OrderDeliveryVerificationService;
use App\Services\New\OrderService;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use Illuminate\Support\Facades\DB;

class RiderTaskService
{
    public const REASON_NOT_FOUND = 'task_not_found';

    public const REASON_WRONG_STATE = 'task_in_wrong_state';

    public const REASON_NOT_ARRIVED = 'arrive_at_pickup_first';

    public const REASON_NOT_READY = 'order_not_ready';

    public const REASON_INVALID_CODE = 'invalid_code';

    public const REASON_SETTLEMENT_FAILED = 'delivery_settlement_failed';

    public function __construct(
        private readonly RiderAssignmentService $assignmentService,
        private readonly QuickOrderMetaService $orderMetaService,
        private readonly OrderService $orderService,
        private readonly OrderDeliveryVerificationService $deliveryVerificationService,
        private readonly DeliveredOrderBridge $deliveredOrderBridge,
        private readonly AuditLogService $auditLogService,
        private readonly RiderPushNotifier $pushNotifier,
    ) {}

    public function arrivedAtPickup(int $taskId, int $riderId): array
    {
        $task = $this->assignmentService->findForRider($taskId, $riderId);

        if ($task === null) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if ($task->status !== RiderAssignment::STATUS_ACCEPTED) {
            return $this->failure(self::REASON_WRONG_STATE);
        }

        if ($task->arrived_pickup_at === null) {
            $task = $this->assignmentService->update($taskId, ['arrived_pickup_at' => now()]);
            $this->orderMetaService->recordEvent($task->order_id, 'rider_arrived_pickup', QuickOrderMetaService::ACTOR_RIDER, $riderId);
        }

        return ['status' => true, 'task' => $task];
    }

    public function confirmPickup(int $taskId, int $riderId, string $pickupCode): array
    {
        $task = RiderAssignment::query()->where('id', $taskId)->where('rider_id', $riderId)->first()?->makeVisible('pickup_code');

        if ($task === null) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if ($task->status !== RiderAssignment::STATUS_ACCEPTED) {
            return $this->failure(self::REASON_WRONG_STATE);
        }

        if ($task->arrived_pickup_at === null) {
            return $this->failure(self::REASON_NOT_ARRIVED);
        }

        $meta = $this->orderMetaService->findBy(['order_id' => $task->order_id]);

        if ($meta === null || $meta->status !== QuickOrderMeta::STATUS_READY) {
            return $this->failure(self::REASON_NOT_READY);
        }

        if (! hash_equals((string) $task->pickup_code, $pickupCode)) {
            return $this->failure(self::REASON_INVALID_CODE);
        }

        $moved = DB::transaction(function () use ($task, $riderId): bool {
            $transitioned = $this->orderMetaService->transition($task->order_id, QuickOrderMeta::STATUS_DISPATCHED, QuickOrderMetaService::ACTOR_RIDER, $riderId);

            if ($transitioned === null) {
                return false;
            }

            $task->update(['status' => RiderAssignment::STATUS_PICKED_UP, 'picked_up_at' => now()]);

            return true;
        });

        if (! $moved) {
            return $this->failure(self::REASON_WRONG_STATE);
        }

        $order = $this->orderService->find(id: $task->order_id, relations: ['customer']);
        $this->pushNotifier->notify($order?->customer?->cm_firebase_token, translate('Your order is on the way'), translate('Your quick delivery order #:order is out for delivery', ['order' => $task->order_id]), $task->order_id);

        return ['status' => true, 'task' => $task->refresh()];
    }

    public function verifyDeliveryOtp(DeliveryMan $rider, int $taskId, string $code): array
    {
        $task = $this->assignmentService->findForRider($taskId, $rider->id);

        if ($task === null) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if ($task->status === RiderAssignment::STATUS_COMPLETED) {
            return ['status' => true, 'task' => $task];
        }

        if ($task->status !== RiderAssignment::STATUS_PICKED_UP) {
            return $this->failure(self::REASON_WRONG_STATE);
        }

        $order = $this->orderService->findForDeliveryman(id: $task->order_id, deliverymanId: $rider->id);

        if ($order === null || (! $task->otp_verified_at && ! $this->orderService->verifyDeliveryCode(order: $order, verificationCode: $code))) {
            return $this->failure(self::REASON_INVALID_CODE);
        }

        $task->update(['otp_verified_at' => $task->otp_verified_at ?? now()]);

        if (! $this->deliveredOrderBridge->markDelivered($rider, $task->order_id)) {
            return $this->failure(self::REASON_SETTLEMENT_FAILED);
        }

        DB::transaction(function () use ($task, $rider): void {
            $task->update(['status' => RiderAssignment::STATUS_COMPLETED, 'delivered_at' => now(), 'active_slot' => null]);
            $this->orderMetaService->transition($task->order_id, QuickOrderMeta::STATUS_DELIVERED, QuickOrderMetaService::ACTOR_RIDER, $rider->id);
        });

        return ['status' => true, 'task' => $task->refresh()];
    }

    public function storeProof(int $taskId, int $riderId, array $images, ?string $failureReason): array
    {
        $task = $this->assignmentService->findForRider($taskId, $riderId);

        if ($task === null) {
            return $this->failure(self::REASON_NOT_FOUND);
        }

        if (! in_array($task->status, [RiderAssignment::STATUS_PICKED_UP, RiderAssignment::STATUS_COMPLETED], true)) {
            return $this->failure(self::REASON_WRONG_STATE);
        }

        foreach ($images as $image) {
            $this->deliveryVerificationService->create(data: ['order_id' => $task->order_id], image: $image);
        }

        if ($failureReason === null) {
            return ['status' => true, 'task' => $task];
        }

        if ($task->status !== RiderAssignment::STATUS_PICKED_UP) {
            return $this->failure(self::REASON_WRONG_STATE);
        }

        $task->update(['status' => RiderAssignment::STATUS_FAILED, 'failed_at' => now(), 'failure_reason' => mb_substr($failureReason, 0, 255), 'active_slot' => null]);
        $this->orderMetaService->recordEvent($task->order_id, 'delivery_failed', QuickOrderMetaService::ACTOR_RIDER, $riderId, $failureReason);
        $this->auditLogService->record(
            action: 'quick_delivery.failed',
            actorType: AuditLogService::ACTOR_DELIVERY_MAN,
            actorId: $riderId,
            subject: $task,
            newValues: ['reason' => $failureReason],
        );

        return ['status' => true, 'task' => $task->refresh()];
    }

    private function failure(string $reason): array
    {
        return ['status' => false, 'reason' => $reason];
    }
}
