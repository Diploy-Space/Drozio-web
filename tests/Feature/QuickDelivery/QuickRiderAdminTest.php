<?php

namespace Tests\Feature\QuickDelivery;

use App\Models\Admin;
use App\Models\RiderAssignment;
use App\Services\New\QuickDelivery\Rider\RiderDispatchService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\QuickDelivery\Concerns\SeedsQuickDelivery;
use Tests\TestCase;

class QuickRiderAdminTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsQuickDelivery;

    private Admin $admin;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->enableFlags('quick_delivery', 'rider_assignment');
        $this->seedStoreAndProduct();
        $this->customer = $this->seedCustomer();
        $this->admin = $this->requireFixture(Admin::query()->find(1), 'super admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public function test_an_admin_can_enable_a_rider_for_quick_delivery_and_set_capacity(): void
    {
        $rider = $this->seedRider(23.8160, 90.4160, ['quick_enabled' => 0, 'seller_id' => 0]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.quick-delivery.riders.save', $rider['id']), ['quick_enabled' => 1, 'quick_capacity' => 3])
            ->assertRedirect();

        $row = DB::table('delivery_men')->where('id', $rider['id'])->first();
        $this->assertSame(1, (int) $row->quick_enabled);
        $this->assertSame(3, (int) $row->quick_capacity);
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'quick_rider.updated')->count());
    }

    public function test_capacity_is_validated(): void
    {
        $rider = $this->seedRider(23.8160, 90.4160, ['seller_id' => 0]);

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.quick-delivery.riders.save', $rider['id']), ['quick_capacity' => 9])
            ->assertSessionHasErrors('quick_capacity');
        $this->assertSame(1, (int) DB::table('delivery_men')->where('id', $rider['id'])->value('quick_capacity'));
    }

    public function test_releasing_a_rider_frees_the_order_for_the_next_offer(): void
    {
        $customerHeaders = $this->actingAsCustomer($this->customer);
        $orderId = $this->placeQuickOrder($customerHeaders);
        $this->vendorAction($orderId, 'accept')->assertOk();
        $first = $this->seedRider(23.8160, 90.4160);
        $second = $this->seedRider(23.8200, 90.4200);

        app(RiderDispatchService::class)->dispatchPending();
        $offerId = RiderAssignment::query()->where('rider_id', $first['id'])->value('id');
        $this->postJson("/api/v6/delivery/offers/{$offerId}/accept", [], $first['headers'])->assertOk();
        $this->assertSame($first['id'], (int) DB::table('orders')->where('id', $orderId)->value('delivery_man_id'));

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.quick-delivery.dispatch-board.release', $offerId))
            ->assertRedirect();

        $this->assertSame('cancelled', RiderAssignment::query()->find($offerId)->status);
        $this->assertNull(DB::table('orders')->where('id', $orderId)->value('delivery_man_id'));

        app(RiderDispatchService::class)->dispatchPending();
        $this->assertSame($second['id'], RiderAssignment::query()->where('order_id', $orderId)->latest('id')->value('rider_id'));
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'quick_dispatch.rider_released')->count());
    }
}
