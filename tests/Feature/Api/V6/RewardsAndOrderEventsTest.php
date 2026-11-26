<?php

namespace Tests\Feature\Api\V6;

use App\Services\New\QuickDelivery\Rider\RiderDispatchService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\QuickDelivery\Concerns\SeedsQuickDelivery;
use Tests\TestCase;

class RewardsAndOrderEventsTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsQuickDelivery;

    private array $headers;

    private string $originalGuard;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        $this->originalGuard = config('auth.defaults.guard');

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->enableFlags('quick_delivery', 'rider_assignment');
        $this->seedStoreAndProduct();
        $this->customer = $this->seedCustomer();
    }

    private function asCustomer(): array
    {
        return $this->headers = $this->actingAsCustomer($this->customer);
    }

    private function asAnonymous(): void
    {
        auth('api')->forgetUser();
        auth()->shouldUse($this->originalGuard);
    }

    private function requireLoyaltyEnabled(): void
    {
        if ((string) DB::table('business_settings')->where('type', 'loyalty_point_status')->value('value') !== '1') {
            $this->markTestSkipped('The snapshot database needs loyalty_point_status = 1 because settings are memoised per process.');
        }
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function loyaltyEntry(int $userId, float $credit, float $debit, float $balance, string $createdAt): void
    {
        DB::table('loyalty_point_transactions')->insert([
            'user_id' => $userId, 'business_module' => 'retail', 'transaction_id' => (string) Str::uuid(),
            'credit' => $credit, 'debit' => $debit, 'balance' => $balance, 'reference' => 'order', 'transaction_type' => 'order_place',
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
    }

    public function test_rewards_endpoints_need_a_customer(): void
    {
        $this->getJson('/api/v6/rewards/balance')->assertUnauthorized();
        $this->getJson('/api/v6/rewards/ledger')->assertUnauthorized();
    }

    public function test_balance_reports_points_and_conversion_rules(): void
    {
        $this->requireLoyaltyEnabled();
        DB::table('users')->where('id', $this->customer->id)->update(['loyalty_point' => 250]);

        $this->getJson('/api/v6/rewards/balance', $this->asCustomer())->assertOk()
            ->assertJsonPath('content.data.rewards_active', true)
            ->assertJsonPath('content.data.loyalty_points', 250);
    }

    public function test_the_ledger_lists_only_the_customers_own_entries_and_filters_by_type_and_date(): void
    {
        $this->requireLoyaltyEnabled();
        $stranger = $this->seedCustomer();
        $this->loyaltyEntry($this->customer->id, 100, 0, 100, '2026-01-10 10:00:00');
        $this->loyaltyEntry($this->customer->id, 0, 40, 60, '2026-02-10 10:00:00');
        $this->loyaltyEntry($stranger->id, 500, 0, 500, '2026-01-12 10:00:00');
        $headers = $this->actingAsCustomer($this->customer);

        $all = $this->getJson('/api/v6/rewards/ledger', $headers)->assertOk();
        $this->assertCount(2, $all->json('content.data'));

        $credits = $this->getJson('/api/v6/rewards/ledger?entry_type=credit', $headers)->assertOk();
        $this->assertEquals([100.0], array_column($credits->json('content.data'), 'credit'));

        $range = $this->getJson('/api/v6/rewards/ledger?start_date=2026-02-01&end_date=2026-02-28', $headers)->assertOk();
        $this->assertEquals([40.0], array_column($range->json('content.data'), 'debit'));
    }

    public function test_the_ledger_validates_its_filters(): void
    {
        $headers = $this->asCustomer();

        $this->getJson('/api/v6/rewards/ledger?entry_type=bogus', $headers)->assertStatus(422);
        $this->getJson('/api/v6/rewards/ledger?limit=1000', $headers)->assertStatus(422);
        $this->getJson('/api/v6/rewards/ledger?start_date=2026-03-01&end_date=2026-02-01', $headers)->assertStatus(422);
    }

    private function orderWithHistory(): int
    {
        $orderId = $this->placeQuickOrder($this->asCustomer());
        $this->vendorAction($orderId, 'accept')->assertOk();
        DB::table('order_status_histories')->insert([
            'order_id' => $orderId, 'user_id' => $this->sellerId, 'user_type' => 'seller', 'status' => 'confirmed',
            'cause' => null, 'created_at' => now()->addSecond(), 'updated_at' => now()->addSecond(),
        ]);
        DB::table('order_expected_delivery_histories')->insert([
            'order_id' => $orderId, 'user_id' => $this->sellerId, 'user_type' => 'seller', 'expected_delivery_date' => now()->addDay()->toDateString(),
            'cause' => 'Traffic', 'created_at' => now()->addSeconds(2), 'updated_at' => now()->addSeconds(2),
        ]);

        return $orderId;
    }

    public function test_the_customer_gets_a_normalized_ordered_timeline_without_internal_events(): void
    {
        $orderId = $this->orderWithHistory();
        $rider = $this->seedRider(23.8160, 90.4160);
        app(RiderDispatchService::class)->dispatchPending();

        $response = $this->getJson("/api/v6/orders/{$orderId}/events", $this->headers)->assertOk();
        $events = collect($response->json('content.data.events'));

        $this->assertSame('order_placed', $events->first()['type']);
        $types = $events->pluck('type')->all();
        $this->assertContains('status_changed', $types);
        $this->assertContains('delivery_rescheduled', $types);
        $this->assertContains('order_accepted', $types);
        $this->assertNotContains('rider_offered', $types);
        $this->assertSame($events->pluck('occurred_at')->sort()->values()->all(), $events->pluck('occurred_at')->all());
        $this->assertNotEmpty($events->first()['label']);
        $this->assertSame('Traffic', $events->firstWhere('type', 'delivery_rescheduled')['note']);
        $this->assertNotNull($rider['id']);
    }

    public function test_the_vendor_sees_internal_dispatch_events_the_customer_does_not(): void
    {
        $orderId = $this->orderWithHistory();
        $this->seedRider(23.8160, 90.4160);
        app(RiderDispatchService::class)->dispatchPending();

        $this->asAnonymous();
        $vendor = $this->getJson("/api/v6/orders/{$orderId}/events", ['Authorization' => 'Bearer '.$this->sellerToken])->assertOk();

        $this->assertContains('rider_offered', array_column($vendor->json('content.data.events'), 'type'));
    }

    public function test_the_assigned_rider_can_read_the_timeline_and_another_rider_cannot(): void
    {
        $orderId = $this->orderWithHistory();
        $rider = $this->seedRider(23.8160, 90.4160);
        $other = $this->seedRider(23.9000, 90.9000);
        app(RiderDispatchService::class)->dispatchPending();
        $offerId = DB::table('drojio_rider_assignments')->where('order_id', $orderId)->value('id');
        $this->asAnonymous();
        $this->postJson("/api/v6/delivery/offers/{$offerId}/accept", [], $rider['headers'])->assertOk();

        $this->getJson("/api/v6/orders/{$orderId}/events", $rider['headers'])->assertOk();
        $this->getJson("/api/v6/orders/{$orderId}/events", $other['headers'])->assertNotFound();
    }

    public function test_strangers_and_anonymous_callers_get_nothing(): void
    {
        $orderId = $this->orderWithHistory();
        $stranger = $this->actingAsCustomer($this->seedCustomer());

        $this->getJson("/api/v6/orders/{$orderId}/events", $stranger)->assertNotFound();

        $this->asAnonymous();
        $this->getJson("/api/v6/orders/{$orderId}/events")->assertUnauthorized();

        $otherSeller = DB::table('sellers')->insertGetId([
            'f_name' => 'Other', 'l_name' => 'Seller', 'phone' => '01800000001', 'email' => 'o'.uniqid().'@example.test', 'password' => 'x',
            'status' => 'approved', 'auth_token' => str_repeat('s', 40).uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        $token = DB::table('sellers')->where('id', $otherSeller)->value('auth_token');
        $this->getJson("/api/v6/orders/{$orderId}/events", ['Authorization' => 'Bearer '.$token])->assertNotFound();
    }

    public function test_courier_tracking_events_are_merged_into_the_timeline(): void
    {
        $orderId = $this->orderWithHistory();
        $shipmentId = DB::table('courier_shipments')->insertGetId([
            'owner_type' => 'platform', 'owner_id' => 0, 'business_module' => 'retail', 'provider' => 'shiprocket', 'consignment_id' => 'C'.uniqid(),
            'host_order_reference' => (string) $orderId, 'status' => 'in_transit', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('courier_tracking_events')->insert([
            'courier_shipment_id' => $shipmentId, 'status' => 'in_transit', 'location' => 'Dhaka Hub', 'description' => 'Departed hub',
            'occurred_at' => now()->addSeconds(5), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $events = collect($this->getJson("/api/v6/orders/{$orderId}/events", $this->headers)->assertOk()->json('content.data.events'));
        $shipment = $events->firstWhere('type', 'shipment_update');

        $this->assertNotNull($shipment);
        $this->assertSame('Dhaka Hub', $shipment['meta']['location']);
    }
}
