<?php

namespace Modules\Wholesale\app\Services\New;

use App\Enums\BusinessModule;
use App\Services\New\OrderService as CoreOrderService;

class OrderService extends CoreOrderService
{
    protected function businessModule(): string
    {
        return BusinessModule::WHOLESALE;
    }
}
