<?php

namespace Tests\Feature\Wholesale\Fulfilment;

use App\Models\User;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Wholesale\app\Models\WarehousePickup;
use Modules\Wholesale\app\Services\New\WarehousePickupService;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsWholesaleOrders;
use Tests\TestCase;

class WarehousePickupTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsWholesaleOrders;

    private User $buyer;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->enableWholesaleFlag();
        $this->seedWholesaleSettings();
        [$this->sellerId, $this->sellerToken] = $this->seedSeller();
        [$this->otherSellerId, $this->otherSellerToken] = $this->seedSeller();
        $this->buyer = $this->seedBuyer();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function schedule(int $orderId, array $payload = [], ?string $token = null)
    {
        return $this->postJson("/api/v6/wholesale/orders/{$orderId}/warehouse-pickup", $payload, $this->sellerAuth($token));
    }

    private function release(int $orderId, int $pickupId, array $payload, ?string $token = null)
    {
        return $this->postJson("/api/v6/wholesale/orders/{$orderId}/warehouse-pickup/{$pickupId}/release", $payload, $this->sellerAuth($token));
    }

    private function releasePayload(string $code): array
    {
        return ['code' => $code, 'receiver_name' => 'Anil Shah', 'receiver_phone' => '9811122233'];
    }

    private function readyPickup(): array
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $pickupId = $this->schedule($orderId)->assertCreated()->json('content.data.pickup.id');
        $code = WarehousePickup::query()->findOrFail($pickupId)->pickup_code;

        return [$orderId, $pickupId, $code];
    }

    public function test_scheduling_uses_the_configured_warehouse_and_hides_the_code_from_the_seller(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $response = $this->schedule($orderId)->assertCreated();

        $response->assertJsonPath('content.data.status', 'ready_for_pickup')
            ->assertJsonPath('content.data.pickup.warehouse_name', 'Central Warehouse')
            ->assertJsonPath('content.data.pickup.pickup_code', null);
        $this->assertStringNotContainsString(WarehousePickup::query()->firstOrFail()->pickup_code, $response->getContent());
        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'));
    }

    public function test_the_buyer_sees_the_code_and_the_seller_never_does(): void
    {
        [$orderId, , $code] = $this->readyPickup();

        $this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment", $this->sellerAuth())->assertOk()->assertJsonPath('content.data.pickup.pickup_code', null);

        $headers = $this->actingAsCustomer($this->buyer);
        $this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment", $headers)->assertOk()->assertJsonPath('content.data.pickup.pickup_code', $code);
    }

    public function test_the_code_is_stored_encrypted(): void
    {
        [, $pickupId, $code] = $this->readyPickup();

        $this->assertNotSame($code, DB::table('drojio_wholesale_warehouse_pickups')->where('id', $pickupId)->value('pickup_code'));
    }

    public function test_scheduling_needs_a_warehouse_a_ready_order_and_an_enabled_method(): void
    {
        $this->seedWholesaleSettings(['warehouse_name' => '', 'warehouse_address' => '']);
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->schedule($orderId)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'warehouse_not_configured');
        $this->schedule($orderId, ['warehouse_name' => 'Own Depot', 'warehouse_address' => '5 Market Lane'])->assertCreated()->assertJsonPath('content.data.pickup.warehouse_name', 'Own Depot');

        $pending = $this->seedWholesaleOrder($this->buyer, null, 'pending');
        $this->schedule($pending, ['warehouse_name' => 'Own Depot', 'warehouse_address' => '5 Market Lane'])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_not_ready_for_fulfilment');

        $this->seedWholesaleSettings(['enabled_methods' => ['local_transport']]);
        $other = $this->seedWholesaleOrder($this->buyer);
        $this->schedule($other)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'fulfilment_method_disabled');
    }

    public function test_a_pickup_cannot_be_scheduled_twice_or_after_dispatch(): void
    {
        [$orderId] = $this->readyPickup();

        $this->schedule($orderId)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'pickup_already_scheduled');

        $dispatched = $this->seedWholesaleOrder($this->buyer);
        $this->postJson("/api/v6/wholesale/orders/{$dispatched}/local-dispatch", $this->dispatchPayload(), $this->sellerAuth())->assertOk();
        DB::table('orders')->where('id', $dispatched)->update(['order_status' => 'confirmed']);
        $this->schedule($dispatched)->assertStatus(422);
    }

    public function test_only_the_owning_seller_can_schedule_or_release(): void
    {
        [$orderId, $pickupId, $code] = $this->readyPickup();

        $this->schedule($this->seedWholesaleOrder($this->buyer), [], $this->otherSellerToken)->assertNotFound();
        $this->release($orderId, $pickupId, $this->releasePayload($code), $this->otherSellerToken)->assertNotFound();
        $this->assertSame('ready', WarehousePickup::query()->findOrFail($pickupId)->status);
    }

    public function test_the_right_code_releases_the_goods_and_completes_the_order(): void
    {
        [$orderId, $pickupId, $code] = $this->readyPickup();

        $this->release($orderId, $pickupId, $this->releasePayload($code))->assertOk()
            ->assertJsonPath('content.data.status', 'picked_up')
            ->assertJsonPath('content.data.pickup.status', 'released')
            ->assertJsonPath('content.data.pickup.receiver_name', 'Anil Shah');

        $this->assertSame('delivered', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame($this->sellerId, (int) WarehousePickup::query()->findOrFail($pickupId)->released_by_seller_id);
        $this->assertSame(['pickup_ready', 'status_changed'], DB::table('drojio_wholesale_fulfilment_events')->where('order_id', $orderId)->orderBy('id')->pluck('type')->all());
    }

    public function test_a_wrong_code_is_refused_counted_and_eventually_locks_the_pickup(): void
    {
        [$orderId, $pickupId, $code] = $this->readyPickup();
        $wrong = $code === '000000' ? '111111' : '000000';

        for ($attempt = 1; $attempt <= WarehousePickup::MAX_FAILED_ATTEMPTS; $attempt++) {
            $this->release($orderId, $pickupId, $this->releasePayload($wrong))->assertStatus(422)->assertJsonPath('errors.0.error_code', 'pickup_code_mismatch');
        }

        $this->assertSame(WarehousePickup::MAX_FAILED_ATTEMPTS, (int) WarehousePickup::query()->findOrFail($pickupId)->failed_attempts);
        $this->release($orderId, $pickupId, $this->releasePayload($code))->assertStatus(422)->assertJsonPath('errors.0.error_code', 'pickup_locked');
        $this->assertNotSame('delivered', DB::table('orders')->where('id', $orderId)->value('order_status'));
    }

    public function test_goods_are_released_only_once(): void
    {
        [$orderId, $pickupId, $code] = $this->readyPickup();

        $this->release($orderId, $pickupId, $this->releasePayload($code))->assertOk();
        $this->release($orderId, $pickupId, $this->releasePayload($code))->assertStatus(422)->assertJsonPath('errors.0.error_code', 'pickup_already_released');
    }

    public function test_an_expired_pickup_cannot_be_released_and_the_sweeper_marks_it(): void
    {
        [$orderId, $pickupId, $code] = $this->readyPickup();
        WarehousePickup::query()->whereKey($pickupId)->update(['expires_at' => now()->subHour()]);

        $this->assertSame(1, app(WarehousePickupService::class)->expireOverdue());
        $this->assertSame(0, app(WarehousePickupService::class)->expireOverdue());
        $this->release($orderId, $pickupId, $this->releasePayload($code))->assertStatus(422)->assertJsonPath('errors.0.error_code', 'pickup_expired');
    }

    public function test_a_release_for_an_unknown_pickup_or_with_bad_input_is_refused(): void
    {
        [$orderId, $pickupId, $code] = $this->readyPickup();

        $this->release($orderId, $pickupId + 999, $this->releasePayload($code))->assertStatus(422)->assertJsonPath('errors.0.error_code', 'pickup_not_found');
        $this->release($orderId, $pickupId, ['code' => '12', 'receiver_name' => '', 'receiver_phone' => 'x'])->assertStatus(422);
        $this->assertSame('ready', WarehousePickup::query()->findOrFail($pickupId)->status);
    }
}
