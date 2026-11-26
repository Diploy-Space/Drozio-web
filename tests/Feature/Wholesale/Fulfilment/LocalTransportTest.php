<?php

namespace Tests\Feature\Wholesale\Fulfilment;

use App\Models\User;
use App\Services\New\Platform\FeatureFlagService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use LogicException;
use Modules\Wholesale\app\Models\FulfilmentEvent;
use Modules\Wholesale\app\Models\Transporter;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsWholesaleOrders;
use Tests\TestCase;

class LocalTransportTest extends TestCase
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
        Storage::fake('local');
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

    public function test_options_show_every_method_for_a_confirmed_order(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $data = $this->getJson("/api/v6/wholesale/orders/{$orderId}/fulfilment-options", $this->sellerAuth())->assertOk()->json('content.data');

        $this->assertTrue($data['order_ready']);
        $this->assertSame(['local_transport', 'shiprocket', 'warehouse_pickup'], array_column($data['methods'], 'method'));
        $this->assertSame([true, false, true], array_column($data['methods'], 'available'));
    }

    public function test_a_pending_order_cannot_be_fulfilled(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer, null, 'pending');

        $this->getJson("/api/v6/wholesale/orders/{$orderId}/fulfilment-options", $this->sellerAuth())->assertOk()->assertJsonPath('content.data.order_ready', false);
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/fulfilment", ['method' => 'local_transport'], $this->sellerAuth())->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_not_ready_for_fulfilment');
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $this->sellerAuth())->assertStatus(422);
    }

    public function test_only_the_owning_seller_and_only_wholesale_orders_are_reachable(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $retailId = $this->seedWholesaleOrder($this->buyer, null, 'confirmed', 'retail');

        $this->getJson("/api/v6/wholesale/orders/{$orderId}/fulfilment-options", $this->sellerAuth($this->otherSellerToken))->assertNotFound();
        $this->getJson("/api/v6/wholesale/orders/{$retailId}/fulfilment-options", $this->sellerAuth())->assertNotFound();
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $this->sellerAuth($this->otherSellerToken))->assertNotFound();
    }

    public function test_the_fulfilment_method_can_be_chosen_and_changed_before_dispatch(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/fulfilment", ['method' => 'warehouse_pickup'], $this->sellerAuth())->assertOk()->assertJsonPath('content.data.method', 'warehouse_pickup');
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/fulfilment", ['method' => 'local_transport'], $this->sellerAuth())->assertOk()->assertJsonPath('content.data.method', 'local_transport');
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/fulfilment", ['method' => 'drone'], $this->sellerAuth())->assertStatus(422);

        $this->assertSame(1, DB::table('drojio_wholesale_fulfilments')->where('order_id', $orderId)->count());
    }

    public function test_a_disabled_method_is_refused_and_reported_unavailable(): void
    {
        $this->seedWholesaleSettings(['enabled_methods' => ['warehouse_pickup']]);
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $options = $this->getJson("/api/v6/wholesale/orders/{$orderId}/fulfilment-options", $this->sellerAuth())->json('content.data.methods');
        $this->assertSame(['local_transport' => false, 'shiprocket' => false, 'warehouse_pickup' => true], collect($options)->pluck('available', 'method')->all());

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/fulfilment", ['method' => 'local_transport'], $this->sellerAuth())->assertStatus(422)->assertJsonPath('errors.0.error_code', 'fulfilment_method_disabled');
    }

    public function test_a_local_dispatch_records_the_transport_and_moves_the_order(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $response = $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $this->sellerAuth())->assertOk();

        $response->assertJsonPath('content.data.status', 'dispatched')
            ->assertJsonPath('content.data.vehicle_number', 'MH12AB1234')
            ->assertJsonPath('content.data.lr_number', 'LR-7788')
            ->assertJsonPath('content.data.live_location', false)
            ->assertJsonPath('content.data.timeline.0.type', 'dispatched');

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame('out_for_delivery', $order->order_status);
        $this->assertSame(now()->addDays(3)->toDateString(), $order->expected_delivery_date);
    }

    public function test_a_dispatched_order_cannot_be_dispatched_again(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $this->sellerAuth())->assertOk();
        DB::table('orders')->where('id', $orderId)->update(['order_status' => 'confirmed']);

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(['lr_number' => 'LR-9']), $this->sellerAuth())->assertStatus(422)->assertJsonPath('errors.0.error_code', 'fulfilment_already_dispatched');
        $this->assertSame('LR-7788', DB::table('drojio_wholesale_fulfilments')->where('order_id', $orderId)->value('lr_number'));
    }

    public function test_the_dispatch_details_are_validated(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $url = "/api/v6/wholesale/orders/{$orderId}/local-dispatch";

        $this->postJson($url, $this->dispatchPayload(['lr_number' => '']), $this->sellerAuth())->assertStatus(422);
        $this->postJson($url, $this->dispatchPayload(['driver_phone' => 'call me']), $this->sellerAuth())->assertStatus(422);
        $this->postJson($url, $this->dispatchPayload(['expected_delivery_date' => now()->subDay()->toDateString()]), $this->sellerAuth())->assertStatus(422);
        $this->postJson($url, $this->dispatchPayload(['transport_charges' => -5]), $this->sellerAuth())->assertStatus(422);
        $this->postJson($url, $this->dispatchPayload(['transporter_name' => null]), $this->sellerAuth())->assertStatus(422);

        $this->assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(0, DB::table('drojio_wholesale_fulfilments')->count());
    }

    public function test_transporters_are_limited_to_active_platform_or_own_entries(): void
    {
        $platform = Transporter::query()->create(['name' => 'Platform Freight']);
        Transporter::query()->create(['name' => 'My Trucks', 'seller_id' => $this->sellerId]);
        $theirs = Transporter::query()->create(['name' => 'Their Trucks', 'seller_id' => $this->otherSellerId]);
        $inactive = Transporter::query()->create(['name' => 'Retired Lines', 'is_active' => false]);

        $names = $this->getJson('/api/v6/wholesale/transporters', $this->sellerAuth())->assertOk()->json('content.data.*.name');
        $this->assertEqualsCanonicalizing(['Platform Freight', 'My Trucks'], $names);

        $orderId = $this->seedWholesaleOrder($this->buyer);
        $url = "/api/v6/wholesale/orders/{$orderId}/local-dispatch";

        $this->postJson($url, $this->dispatchPayload(['transporter_id' => $theirs->id, 'transporter_name' => null]), $this->sellerAuth())->assertStatus(422)->assertJsonPath('errors.0.error_code', 'transporter_not_available');
        $this->postJson($url, $this->dispatchPayload(['transporter_id' => $inactive->id, 'transporter_name' => null]), $this->sellerAuth())->assertStatus(422);
        $this->postJson($url, $this->dispatchPayload(['transporter_id' => $platform->id, 'transporter_name' => null]), $this->sellerAuth())->assertOk()->assertJsonPath('content.data.transporter_name', 'Platform Freight');
    }

    public function test_the_dispatch_document_is_private_to_the_owning_seller(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $file = UploadedFile::fake()->create('bilty.pdf', 120, 'application/pdf');

        $this->post("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload() + ['dispatch_document' => $file], $this->sellerAuth() + ['Accept' => 'application/json'])->assertOk()->assertJsonPath('content.data.has_dispatch_document', true);

        $this->assertCount(1, Storage::disk('local')->allFiles("wholesale/dispatch/{$orderId}"));
        $this->assertStringNotContainsString('dispatch_document_path', json_encode($this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment", $this->sellerAuth())->json()));

        $this->get("/api/v6/wholesale/orders/{$orderId}/dispatch-document", $this->sellerAuth() + ['Accept' => 'application/json'])->assertOk();
        $this->get("/api/v6/wholesale/orders/{$orderId}/dispatch-document", $this->sellerAuth($this->otherSellerToken) + ['Accept' => 'application/json'])->assertNotFound();
    }

    public function test_a_non_pdf_non_image_document_is_rejected(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->post("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload() + ['dispatch_document' => UploadedFile::fake()->create('run.exe', 10)], $this->sellerAuth() + ['Accept' => 'application/json'])->assertStatus(422);
    }

    public function test_the_buyer_and_the_seller_can_read_the_shipment_but_nobody_else(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $this->sellerAuth())->assertOk();

        $this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment", $this->sellerAuth())->assertOk()->assertJsonPath('content.data.lr_number', 'LR-7788');

        $headers = $this->actingAsCustomer($this->buyer);
        $this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment", $headers)->assertOk()->assertJsonPath('content.data.vehicle_number', 'MH12AB1234');

        $this->actingAsCustomer($this->seedBuyer());
        $this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment", $headers)->assertNotFound();

        $this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment")->assertUnauthorized();
        $this->getJson("/api/v6/wholesale/orders/{$orderId}/shipment", $this->sellerAuth($this->otherSellerToken))->assertNotFound();
    }

    public function test_a_replayed_dispatch_with_the_same_key_does_not_repeat(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $headers = $this->sellerAuth() + ['Idempotency-Key' => 'wh-dispatch-1'];

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $headers)->assertOk();
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $headers)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, DB::table('drojio_wholesale_fulfilment_events')->where('order_id', $orderId)->where('type', 'dispatched')->count());
    }

    public function test_the_feature_flag_switches_the_whole_family_off(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'wholesale_fulfilment'])->id, false);

        $this->getJson("/api/v6/wholesale/orders/{$orderId}/fulfilment-options", $this->sellerAuth())->assertForbidden();
        $this->getJson('/api/v6/wholesale/transporters', $this->sellerAuth())->assertForbidden();
    }

    public function test_fulfilment_events_cannot_be_rewritten(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/local-dispatch", $this->dispatchPayload(), $this->sellerAuth())->assertOk();

        $event = FulfilmentEvent::query()->firstOrFail();

        $this->expectException(LogicException::class);
        $event->update(['note' => 'edited']);
    }
}
