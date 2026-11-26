<?php

namespace App\Services\New\QuickDelivery\Rider;

use App\Models\User;
use App\Services\New\QuickDelivery\QuickOrderMetaService;

class QuickChannelAuthorizer
{
    public function __construct(private readonly QuickOrderMetaService $orderMetaService) {}

    public function canListenToOrder(?User $customer, int $orderId): bool
    {
        return $customer !== null && $this->orderMetaService->findForCustomer($orderId, $customer->id) !== null;
    }
}
