<?php

namespace App\Services\New\QuickDelivery;

use App\Models\QuickOrderMeta;
use App\Services\New\OrderDetailService;
use App\Services\New\OrderService;
use App\Services\New\ProductRetailService;

class QuickOrderCoreSyncService
{
    private const CORE_STATUS = [
        QuickOrderMeta::STATUS_ACCEPTED => OrderService::STATUS_CONFIRMED,
        QuickOrderMeta::STATUS_READY => OrderService::STATUS_PROCESSING,
        QuickOrderMeta::STATUS_DISPATCHED => OrderService::STATUS_OUT_FOR_DELIVERY,
        QuickOrderMeta::STATUS_CANCELLED => OrderService::STATUS_CANCELED,
        QuickOrderMeta::STATUS_REJECTED => OrderService::STATUS_CANCELED,
    ];

    public function __construct(
        private readonly OrderService $orderService,
        private readonly OrderDetailService $orderDetailService,
        private readonly ProductRetailService $productService,
    ) {}

    public function sync(int $orderId, string $quickStatus): void
    {
        $coreStatus = self::CORE_STATUS[$quickStatus] ?? null;

        if ($coreStatus === null) {
            return;
        }

        if ($coreStatus === OrderService::STATUS_CANCELED) {
            $this->restoreStock($orderId);
        }

        $this->orderService->updateWhere(['id' => $orderId], ['order_status' => $coreStatus]);
    }

    private function restoreStock(int $orderId): void
    {
        $lines = $this->orderDetailService->getList(dataLimit: 'all', filters: ['order_id' => $orderId]);

        foreach ($lines as $line) {
            $change = $this->productService->updateStockForOrderDetail(
                orderDetail: $line,
                status: OrderService::STATUS_CANCELED,
            );

            if ($change !== null) {
                $this->orderDetailService->update(id: $line->id, data: $change);
            }
        }
    }
}
