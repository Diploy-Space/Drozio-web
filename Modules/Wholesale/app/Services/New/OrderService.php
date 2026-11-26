<?php

namespace Modules\Wholesale\app\Services\New;

use App\Enums\BusinessModule;
use App\Services\New\OrderService as CoreOrderService;
use Illuminate\Database\Eloquent\Model;

class OrderService extends CoreOrderService
{
    protected function businessModule(): string
    {
        return BusinessModule::WHOLESALE;
    }

    public function lockById(int $orderId): ?Model
    {
        return $this->query()->whereKey($orderId)->lockForUpdate()->first();
    }
}
