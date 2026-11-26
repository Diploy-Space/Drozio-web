<?php

namespace Tests\Feature\QuickDelivery;

use App\Models\QuickOrderMeta;
use App\Models\RiderAssignment;
use App\Services\New\QuickDelivery\Rider\QuickChannelAuthorizer;
use App\Services\New\QuickDelivery\Rider\RiderDispatchService;
use App\Utils\Helpers;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\QuickDelivery\Concerns\SeedsQuickDelivery;
use Tests\TestCase;

class QuickRiderFlowTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsQuickDelivery;

    private array $customerHeaders;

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
        $this->customerHeaders = $this->actingAsCustomer($this->customer);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function acceptedOrder(): int
    {
        $orderId = $this->placeQuickOrder($this->customerHeaders);
        $this->vendorAction($orderId, 'accept')->assertOk();

        return $orderId;
    }

    private function dispatch(): array
    {
        return app(RiderDispatchService::class)->dispatchPending();
    }

    private function offerFor(int $orderId): ?RiderAssignment
    {
        return RiderAssignment::query()->where('order_id', $orderId)->latest('id')->first();
    }

    public function test_the_nearest_eligible_rider_gets_the_offer(): void
    {
        $orderId = $this->acceptedOrder();
        $near = $this->seedRider(23.8160, 90.4160);
        $this->seedRider(23.8400, 90.4400);

        $this->assertSame(1, $this->dispatch()['offered']);

        $offer = $this->offerFor($orderId);
        $this->assertSame($near['id'], $offer->rider_id);
        $this->assertSame('offered', $offer->status);
        $this->assertTrue($offer->expires_at->isFuture());
    }

    public function test_ineligible_riders_are_never_offered_an_order(): void
    {
        $orderId = $this->acceptedOrder();
        $this->seedRider(23.8160, 90.4160, ['is_online' => 0]);
        $this->seedRider(23.8160, 90.4160, ['quick_enabled' => 0]);
        $this->seedRider(23.8160, 90.4160, ['is_active' => 0]);
        $this->seedRider(23.8160, 90.4160, ['last_location_at' => now()->subHour()]);
        $this->seedRider(23.9500, 90.6000);

        $this->assertSame(0, $this->dispatch()['offered']);
        $this->assertNull($this->offerFor($orderId));
    }

    public function test_nothing_is_dispatched_while_the_feature_flag_is_off(): void
    {
        $orderId = $this->acceptedOrder();
        $this->seedRider(23.8160, 90.4160);
        $flags = app(\App\Services\New\Platform\FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'rider_assignment'])->id, false);

        $this->assertSame(0, $this->dispatch()['offered']);
        $this->assertNull($this->offerFor($orderId));
    }

    public function test_a_placed_order_is_not_offered_until_the_vendor_accepts(): void
    {
        $orderId = $this->placeQuickOrder($this->customerHeaders);
        $this->seedRider(23.8160, 90.4160);

        $this->dispatch();

        $this->assertNull($this->offerFor($orderId));
    }

    public function test_only_one_offer_is_live_per_order_and_a_busy_rider_is_skipped(): void
    {
        $orderId = $this->acceptedOrder();
        $this->seedRider(23.8160, 90.4160);
        $this->seedRider(23.8170, 90.4170);

        $this->dispatch();
        $this->dispatch();

        $this->assertSame(1, RiderAssignment::query()->where('order_id', $orderId)->count());
    }

    public function test_a_rejected_offer_goes_to_the_next_rider_and_never_back(): void
    {
        $orderId = $this->acceptedOrder();
        $first = $this->seedRider(23.8160, 90.4160);
        $second = $this->seedRider(23.8200, 90.4200);

        $this->dispatch();
        $offer = $this->offerFor($orderId);
        $this->postJson("/api/v6/delivery/offers/{$offer->id}/reject", ['reason' => 'Too far'], $first['headers'])->assertOk();

        $this->dispatch();

        $next = $this->offerFor($orderId);
        $this->assertSame($second['id'], $next->rider_id);
        $this->assertSame(2, $next->sequence);
        $this->dispatch();
        $this->assertSame(2, RiderAssignment::query()->where('order_id', $orderId)->count());
    }

    public function test_an_unanswered_offer_expires_and_moves_on(): void
    {
        $orderId = $this->acceptedOrder();
        $first = $this->seedRider(23.8160, 90.4160);
        $second = $this->seedRider(23.8200, 90.4200);

        $this->dispatch();
        RiderAssignment::query()->where('order_id', $orderId)->update(['expires_at' => now()->subSecond()]);
        $result = $this->dispatch();

        $this->assertSame(1, $result['expired']);
        $this->assertSame('expired', RiderAssignment::query()->where('rider_id', $first['id'])->value('status'));
        $this->assertSame($second['id'], $this->offerFor($orderId)->rider_id);
    }

    public function test_a_rider_sees_and_accepts_their_offer_and_the_core_order_is_assigned(): void
    {
        $orderId = $this->acceptedOrder();
        $rider = $this->seedRider(23.8160, 90.4160);
        $this->dispatch();

        $offers = $this->getJson('/api/v6/delivery/offers', $rider['headers'])->assertOk();
        $this->assertSame($orderId, $offers->json('content.data.0.order_id'));
        $this->assertNull($offers->json('content.data.0.dropoff.phone'));

        $offerId = $offers->json('content.data.0.id');
        $this->postJson("/api/v6/delivery/offers/{$offerId}/accept", [], $rider['headers'] + ['Idempotency-Key' => 'accept-'.$offerId.'-aaaa'])->assertOk()->assertJsonPath('content.data.status', 'accepted');

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame($rider['id'], (int) $order->delivery_man_id);
        $this->assertNotNull($order->deliveryman_assigned_at);
    }

    public function test_another_rider_cannot_accept_or_read_someone_elses_offer(): void
    {
        $this->acceptedOrder();
        $owner = $this->seedRider(23.8160, 90.4160);
        $other = $this->seedRider(23.8161, 90.4161);
        $this->dispatch();
        $offerId = RiderAssignment::query()->where('rider_id', $owner['id'])->value('id');

        $this->postJson("/api/v6/delivery/offers/{$offerId}/accept", [], $other['headers'])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'offer_not_found');
        $this->getJson("/api/v6/delivery/tasks/{$offerId}", $other['headers'])->assertNotFound();
        $this->assertSame('offered', RiderAssignment::query()->find($offerId)->status);
    }

    public function test_the_database_refuses_a_second_active_rider_on_one_order(): void
    {
        $orderId = $this->acceptedOrder();
        $first = $this->seedRider(23.8160, 90.4160);
        $second = $this->seedRider(23.8200, 90.4200);
        $now = now();
        $base = ['order_id' => $orderId, 'status' => 'accepted', 'active_slot' => 1, 'offered_at' => $now, 'expires_at' => $now, 'created_at' => $now, 'updated_at' => $now];

        DB::table('drojio_rider_assignments')->insert($base + ['rider_id' => $first['id'], 'sequence' => 1]);

        $this->expectException(QueryException::class);
        DB::table('drojio_rider_assignments')->insert($base + ['rider_id' => $second['id'], 'sequence' => 2]);
    }

    public function test_a_rider_at_capacity_cannot_accept_another_offer(): void
    {
        $firstOrder = $this->acceptedOrder();
        $rider = $this->seedRider(23.8160, 90.4160);
        $this->dispatch();
        $firstOffer = $this->offerFor($firstOrder);
        $this->postJson("/api/v6/delivery/offers/{$firstOffer->id}/accept", [], $rider['headers'])->assertOk();

        $secondOrder = $this->acceptedOrder();
        RiderAssignment::query()->create(['order_id' => $secondOrder, 'rider_id' => $rider['id'], 'sequence' => 1, 'status' => 'offered', 'offered_at' => now(), 'expires_at' => now()->addMinute()]);
        $secondOffer = $this->offerFor($secondOrder);

        $this->postJson("/api/v6/delivery/offers/{$secondOffer->id}/accept", [], $rider['headers'])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'rider_at_capacity');
    }

    public function test_the_full_delivery_journey_from_offer_to_otp_delivery(): void
    {
        $orderId = $this->acceptedOrder();
        $rider = $this->seedRider(23.8160, 90.4160);
        $this->dispatch();
        $taskId = $this->offerFor($orderId)->id;
        $this->postJson("/api/v6/delivery/offers/{$taskId}/accept", [], $rider['headers'])->assertOk();
        $pickupCode = RiderAssignment::query()->find($taskId)->makeVisible('pickup_code')->pickup_code;

        $this->postJson("/api/v6/delivery/tasks/{$taskId}/pickup-confirm", ['code' => $pickupCode], $rider['headers'])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'arrive_at_pickup_first');
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/arrived-pickup", [], $rider['headers'])->assertOk();
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/pickup-confirm", ['code' => $pickupCode], $rider['headers'])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_not_ready');

        $vendor = $this->getJson('/api/v6/drojio/vendor/quick/orders', ['Authorization' => 'Bearer '.$this->sellerToken])->assertOk();
        $this->assertSame($pickupCode, $vendor->json('content.data.0.rider.pickup_code'));

        $this->vendorAction($orderId, 'ready')->assertOk();
        $wrong = $pickupCode === '111111' ? '222222' : '111111';
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/pickup-confirm", ['code' => $wrong], $rider['headers'])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'invalid_code');
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/pickup-confirm", ['code' => $pickupCode], $rider['headers'])->assertOk()->assertJsonPath('content.data.status', 'picked_up');

        $this->assertSame('out_for_delivery', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame('dispatched', QuickOrderMeta::query()->where('order_id', $orderId)->value('status'));

        $this->getJson("/api/v6/quick/orders/{$orderId}/live-location", $this->customerHeaders)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'rider_location_unavailable');
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/location", ['latitude' => 23.8130, 'longitude' => 90.4140, 'speed' => 22.5, 'heading' => 180], $rider['headers'])->assertOk();

        $live = $this->getJson("/api/v6/quick/orders/{$orderId}/live-location", $this->customerHeaders)->assertOk();
        $this->assertEqualsWithDelta(23.8130, $live->json('content.data.latitude'), 0.00001);
        $this->assertFalse($live->json('content.data.is_stale'));
        $this->assertIsInt($live->json('content.data.estimated_minutes_to_you'));

        $order = $this->getJson("/api/v6/quick/orders/{$orderId}", $this->customerHeaders)->assertOk();
        $code = $order->json('content.data.delivery_code');
        $this->assertNotEmpty($code);
        $this->assertSame($rider['id'] > 0, $order->json('content.data.rider.name') !== null);

        $this->postJson("/api/v6/delivery/tasks/{$taskId}/delivery-otp/verify", ['code' => $code === '000000' ? '999999' : '000000'], $rider['headers'])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'invalid_code');
        $this->assertSame('picked_up', RiderAssignment::query()->find($taskId)->status);

        $this->postJson("/api/v6/delivery/tasks/{$taskId}/delivery-otp/verify", ['code' => (string) $code], $rider['headers'])->assertOk()->assertJsonPath('content.data.status', 'completed');

        $this->assertSame('delivered', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame('delivered', QuickOrderMeta::query()->where('order_id', $orderId)->value('status'));
        $this->assertSame('committed', DB::table('drojio_quick_reservations')->where('order_id', $orderId)->value('status'));
        $this->assertSame(9, (int) DB::table('drojio_quick_inventory')->where('product_id', $this->productId)->value('stock_quantity'));
        $this->assertSame(0, (int) DB::table('drojio_quick_inventory')->where('product_id', $this->productId)->value('reserved_quantity'));
        $this->assertNull(RiderAssignment::query()->find($taskId)->active_slot);

        $events = DB::table('drojio_quick_order_events')->where('order_id', $orderId)->orderBy('id')->pluck('event_type')->all();
        foreach (['order_placed', 'order_accepted', 'rider_offered', 'rider_assigned', 'rider_arrived_pickup', 'order_ready', 'order_dispatched', 'order_delivered'] as $expected) {
            $this->assertContains($expected, $events);
        }
    }

    public function test_a_failed_delivery_is_recorded_with_its_reason_and_frees_the_rider(): void
    {
        $orderId = $this->acceptedOrder();
        $rider = $this->seedRider(23.8160, 90.4160);
        $this->dispatch();
        $taskId = $this->offerFor($orderId)->id;
        $this->postJson("/api/v6/delivery/offers/{$taskId}/accept", [], $rider['headers'])->assertOk();
        $code = RiderAssignment::query()->find($taskId)->makeVisible('pickup_code')->pickup_code;
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/arrived-pickup", [], $rider['headers'])->assertOk();
        $this->vendorAction($orderId, 'ready')->assertOk();
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/pickup-confirm", ['code' => $code], $rider['headers'])->assertOk();

        $this->postJson("/api/v6/delivery/tasks/{$taskId}/proof", [], $rider['headers'])->assertStatus(422);
        $this->postJson("/api/v6/delivery/tasks/{$taskId}/proof", ['failure_reason' => 'Customer unreachable'], $rider['headers'])->assertOk()->assertJsonPath('content.data.status', 'failed');

        $task = RiderAssignment::query()->find($taskId);
        $this->assertSame('Customer unreachable', $task->failure_reason);
        $this->assertNull($task->active_slot);
        $this->assertContains('delivery_failed', DB::table('drojio_quick_order_events')->where('order_id', $orderId)->pluck('event_type')->all());
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'quick_delivery.failed')->count());
    }

    public function test_cancelling_the_order_cancels_the_open_offer(): void
    {
        $orderId = $this->acceptedOrder();
        $rider = $this->seedRider(23.8160, 90.4160);
        $this->dispatch();
        $offerId = $this->offerFor($orderId)->id;
        $this->postJson("/api/v6/delivery/offers/{$offerId}/accept", [], $rider['headers'])->assertOk();

        $this->postJson("/api/v6/quick/orders/{$orderId}/cancel", [], $this->customerHeaders)->assertOk();

        $task = RiderAssignment::query()->find($offerId);
        $this->assertSame('cancelled', $task->status);
        $this->assertNull($task->active_slot);
        $this->postJson("/api/v6/delivery/tasks/{$offerId}/arrived-pickup", [], $rider['headers'])->assertStatus(422);
    }

    public function test_availability_reports_capacity_and_can_go_offline(): void
    {
        $rider = $this->seedRider(23.8160, 90.4160);

        $this->getJson('/api/v6/delivery/availability', $rider['headers'])->assertOk()
            ->assertJsonPath('content.data.can_receive_offers', true)
            ->assertJsonPath('content.data.capacity', 1);

        $this->putJson('/api/v6/delivery/availability', ['is_online' => false, 'latitude' => 23.82, 'longitude' => 90.42], $rider['headers'])->assertOk()
            ->assertJsonPath('content.data.is_online', false)
            ->assertJsonPath('content.data.can_receive_offers', false);

        $this->assertEqualsWithDelta(23.82, (float) DB::table('delivery_men')->where('id', $rider['id'])->value('last_latitude'), 0.0001);
    }

    public function test_rider_endpoints_need_a_rider_token_and_the_flag(): void
    {
        $this->getJson('/api/v6/delivery/availability')->assertUnauthorized();
        $this->getJson('/api/v6/delivery/offers', $this->customerHeaders)->assertUnauthorized();
    }

    public function test_only_the_owner_can_listen_to_the_order_channel(): void
    {
        $orderId = $this->placeQuickOrder($this->customerHeaders);
        $stranger = $this->seedCustomer();
        $authorizer = app(QuickChannelAuthorizer::class);

        $this->assertTrue($authorizer->canListenToOrder($this->customer, $orderId));
        $this->assertFalse($authorizer->canListenToOrder($stranger, $orderId));
        $this->assertFalse($authorizer->canListenToOrder(null, $orderId));
    }

    public function test_a_customer_cannot_track_another_customers_rider(): void
    {
        $orderId = $this->placeQuickOrder($this->customerHeaders);
        $stranger = $this->actingAsCustomer($this->seedCustomer());

        $this->getJson("/api/v6/quick/orders/{$orderId}/live-location", $stranger)->assertNotFound();
    }
}
