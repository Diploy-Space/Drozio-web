<?php

namespace Tests\Feature\QuickDelivery;

use App\Models\QuickOrderMeta;
use App\Models\QuickReservation;
use App\Services\New\QuickDelivery\QuickOrderCoreSyncService;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use App\Services\New\QuickDelivery\QuickReservationService;
use ReflectionClass;
use Tests\TestCase;

class QuickOrderLifecycleTest extends TestCase
{
    private function service(): QuickOrderMetaService
    {
        return new QuickOrderMetaService(
            new QuickOrderMeta(),
            new QuickReservationService(new QuickReservation()),
            (new ReflectionClass(QuickOrderCoreSyncService::class))->newInstanceWithoutConstructor(),
        );
    }

    public function test_the_happy_path_transitions_are_allowed_in_order(): void
    {
        $service = $this->service();

        $this->assertTrue($service->canTransition('placed', 'accepted'));
        $this->assertTrue($service->canTransition('accepted', 'ready'));
        $this->assertTrue($service->canTransition('ready', 'dispatched'));
        $this->assertTrue($service->canTransition('dispatched', 'delivered'));
    }

    public function test_steps_cannot_be_skipped_or_reversed(): void
    {
        $service = $this->service();

        $this->assertFalse($service->canTransition('placed', 'ready'));
        $this->assertFalse($service->canTransition('placed', 'delivered'));
        $this->assertFalse($service->canTransition('ready', 'accepted'));
        $this->assertFalse($service->canTransition('delivered', 'cancelled'));
    }

    public function test_a_dispatched_order_cannot_be_cancelled(): void
    {
        $this->assertFalse($this->service()->canTransition('dispatched', 'cancelled'));
    }

    public function test_only_placed_orders_can_be_rejected(): void
    {
        $service = $this->service();

        $this->assertTrue($service->canTransition('placed', 'rejected'));
        $this->assertFalse($service->canTransition('accepted', 'rejected'));
    }

    public function test_customers_can_cancel_only_before_the_store_has_it_ready(): void
    {
        $service = $this->service();

        $this->assertTrue($service->canCustomerCancel(new QuickOrderMeta(['status' => 'placed'])));
        $this->assertTrue($service->canCustomerCancel(new QuickOrderMeta(['status' => 'accepted'])));
        $this->assertFalse($service->canCustomerCancel(new QuickOrderMeta(['status' => 'ready'])));
        $this->assertFalse($service->canCustomerCancel(new QuickOrderMeta(['status' => 'dispatched'])));
    }
}
