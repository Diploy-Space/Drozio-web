<?php

namespace App\Services\New\QuickDelivery\Escalation;

use App\Jobs\Quick\DeliverEscalationJob;
use App\Models\EscalationStep;
use App\Models\OrderEscalation;
use App\Models\QuickOrderMeta;
use App\Services\New\Platform\AuditLogService;
use App\Services\New\Platform\FeatureFlagService;
use App\Services\New\QuickDelivery\Escalation\Channels\EmailChannel;
use App\Services\New\QuickDelivery\Escalation\Channels\VoiceChannel;
use App\Services\New\QuickDelivery\Escalation\Channels\WhatsAppChannel;
use App\Services\New\QuickDelivery\QuickOrderMetaService;

class EscalationProcessorService
{
    public const FEATURE_FLAG = 'quick_escalation';

    private const LOOKBACK_HOURS = 24;

    public function __construct(
        private readonly EscalationStepService $stepService,
        private readonly OrderEscalationService $escalationService,
        private readonly QuickOrderMetaService $orderMetaService,
        private readonly FeatureFlagService $featureFlagService,
        private readonly AuditLogService $auditLogService,
    ) {}

    public function queueDue(): int
    {
        if (! $this->featureFlagService->isEnabled(self::FEATURE_FLAG)) {
            return 0;
        }

        $steps = $this->stepService->getList(['is_active' => true]);

        if ($steps->isEmpty()) {
            return 0;
        }

        $orders = $this->orderMetaService->getList(
            dataLimit: 'all',
            relations: [],
            filters: ['status' => QuickOrderMeta::STATUS_PLACED],
        )->where('created_at', '>=', now()->subHours(self::LOOKBACK_HOURS));

        $history = $this->escalationService->getForOrders($orders->pluck('order_id')->all())->groupBy('order_id');
        $queued = 0;

        foreach ($orders as $order) {
            foreach ($steps as $step) {
                $attempt = $this->nextAttempt($order, $step, $history->get($order->order_id, collect()));

                if ($attempt === null) {
                    continue;
                }

                $escalation = $this->escalationService->create([
                    'order_id' => $order->order_id,
                    'step_id' => $step->id,
                    'channel' => $step->channel,
                    'attempt' => $attempt,
                    'scheduled_at' => now(),
                ]);

                if ($escalation !== null) {
                    DeliverEscalationJob::dispatch($escalation->id);
                    $queued++;
                }
            }
        }

        return $queued;
    }

    public function nextAttempt(QuickOrderMeta $order, EscalationStep $step, $history): ?int
    {
        if (now()->lt($order->created_at->copy()->addSeconds($step->delay_seconds))) {
            return null;
        }

        $attempts = $history->where('step_id', $step->id)->sortBy('attempt');

        if ($attempts->isEmpty()) {
            return 1;
        }

        $last = $attempts->last();

        if ($last->status !== OrderEscalation::STATUS_FAILED || $last->attempt >= $step->max_attempts) {
            return null;
        }

        return $last->updated_at->copy()->addSeconds($step->retry_interval_seconds)->lte(now()) ? $last->attempt + 1 : null;
    }

    public function deliver(int $escalationId): void
    {
        $escalation = $this->escalationService->claim($escalationId);

        if ($escalation === null) {
            return;
        }

        $meta = $this->orderMetaService->findBy(['order_id' => $escalation->order_id], ['order.seller.shop']);
        $step = $escalation->step_id === null ? null : $this->stepService->find($escalation->step_id);

        if ($meta === null || $meta->status !== QuickOrderMeta::STATUS_PLACED) {
            $this->escalationService->skip($escalation, 'order_no_longer_pending');

            return;
        }

        if ($step === null || ! $step->is_active) {
            $this->escalationService->skip($escalation, 'step_inactive');

            return;
        }

        $result = $escalation->channel === EscalationStep::CHANNEL_AUTO_CANCEL
            ? $this->autoCancel($meta)
            : $this->channel($escalation->channel)->send($this->context($meta));

        $this->escalationService->recordResult($escalation, $result);
    }

    private function autoCancel(QuickOrderMeta $meta): array
    {
        $cancelled = $this->orderMetaService->transition(
            orderId: $meta->order_id,
            to: QuickOrderMeta::STATUS_CANCELLED,
            actorType: QuickOrderMetaService::ACTOR_SYSTEM,
            note: 'Vendor did not respond in time',
            isPaid: $meta->order?->payment_status === 'paid',
        );

        if ($cancelled !== null) {
            $this->escalationService->skipQueuedForOrder($meta->order_id, 'order_no_longer_pending');
            $this->auditLogService->record(
                action: 'quick_order.auto_cancelled',
                actorType: AuditLogService::ACTOR_SYSTEM,
                actorId: null,
                subject: $meta,
                oldValues: ['status' => QuickOrderMeta::STATUS_PLACED],
                newValues: ['status' => QuickOrderMeta::STATUS_CANCELLED],
            );
        }

        return ['ok' => $cancelled !== null, 'provider' => 'internal', 'reference' => null, 'response' => [], 'error' => $cancelled === null ? 'transition_rejected' : null];
    }

    private function channel(string $channel): EscalationChannel
    {
        return match ($channel) {
            EscalationStep::CHANNEL_WHATSAPP => app(WhatsAppChannel::class),
            EscalationStep::CHANNEL_EMAIL => app(EmailChannel::class),
            EscalationStep::CHANNEL_VOICE => app(VoiceChannel::class),
        };
    }

    private function context(QuickOrderMeta $meta): array
    {
        $seller = $meta->order?->seller;

        return [
            'order_id' => $meta->order_id,
            'order_amount' => $meta->order?->order_amount,
            'waiting_seconds' => (int) $meta->created_at->diffInSeconds(now()),
            'shop_name' => $seller?->shop?->name,
            'seller_phone' => $seller?->phone,
            'seller_email' => $seller?->email,
        ];
    }
}
