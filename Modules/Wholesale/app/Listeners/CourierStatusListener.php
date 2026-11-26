<?php

namespace Modules\Wholesale\app\Listeners;

use Modules\Courier\app\Events\ShipmentStatusUpdated;
use Modules\Wholesale\app\Services\New\FulfilmentService;

class CourierStatusListener
{
    public function __construct(private readonly FulfilmentService $fulfilmentService) {}

    public function handle(ShipmentStatusUpdated $event): void
    {
        $this->fulfilmentService->syncCourierStatus($event->consignmentId, $event->status->value);
    }
}
