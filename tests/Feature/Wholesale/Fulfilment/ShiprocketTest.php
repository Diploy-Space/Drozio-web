<?php

namespace Tests\Feature\Wholesale\Fulfilment;

use App\Models\User;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\Courier\app\Enums\ShipmentStatus;
use Modules\Courier\app\Events\ShipmentStatusUpdated;
use Modules\Wholesale\app\Services\New\FulfilmentService;
use Modules\Wholesale\app\Services\New\ShiprocketGateway;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Wholesale\Fulfilment\Concerns\FakeShiprocketGateway;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsWholesaleOrders;
use Tests\TestCase;

class ShiprocketTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsWholesaleOrders;

    private User $buyer;

    private FakeShiprocketGateway $gateway;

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
        $this->gateway = app(FakeShiprocketGateway::class);
        $this->app->instance(ShiprocketGateway::class, $this->gateway);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function parcel(array $overrides = []): array
    {
        return array_merge(['weight_kg' => 12.5, 'length_cm' => 40, 'breadth_cm' => 30, 'height_cm' => 25], $overrides);
    }

    private function book(int $orderId, array $payload = [], ?string $token = null)
    {
        return $this->postJson("/api/v6/wholesale/orders/{$orderId}/shiprocket/book", $payload ?: $this->parcel(), $this->sellerAuth($token));
    }

    public function test_shiprocket_is_unavailable_until_the_courier_provider_is_enabled(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $this->gateway->available = false;

        $options = $this->getJson("/api/v6/wholesale/orders/{$orderId}/fulfilment-options", $this->sellerAuth())->json('content.data.methods');
        $this->assertSame(['local_transport' => true, 'shiprocket' => false, 'warehouse_pickup' => true], collect($options)->pluck('available', 'method')->all());

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/shiprocket/quote", $this->parcel(), $this->sellerAuth())->assertStatus(422)->assertJsonPath('errors.0.error_code', 'fulfilment_method_disabled');
        $this->book($orderId)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'fulfilment_method_disabled');
        $this->assertSame([], $this->gateway->bookCalls);
    }

    public function test_a_quote_returns_the_rate_without_creating_anything(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/shiprocket/quote", $this->parcel(), $this->sellerAuth())->assertOk()
            ->assertJsonPath('content.data.total_cost', 640)
            ->assertJsonPath('content.data.currency', 'INR');

        $this->assertSame(0, DB::table('drojio_wholesale_fulfilments')->count());
    }

    public function test_a_failed_quote_is_reported_without_leaking_provider_detail(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $this->gateway->quoteResult = null;

        $this->postJson("/api/v6/wholesale/orders/{$orderId}/shiprocket/quote", $this->parcel(), $this->sellerAuth())->assertStatus(422)->assertJsonPath('errors.0.error_code', 'shiprocket_request_failed');
    }

    public function test_the_parcel_details_are_validated(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->book($orderId, ['weight_kg' => 0])->assertStatus(422);
        $this->book($orderId, ['length_cm' => 10])->assertStatus(422);
        $this->book($orderId, $this->parcel(['weight_kg' => 99999]))->assertStatus(422);
        $this->book($orderId, $this->parcel(['height_cm' => 0]))->assertStatus(422);
        $this->assertSame([], $this->gateway->bookCalls);
    }

    public function test_booking_records_the_awb_courier_charges_and_tracking_link(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->book($orderId)->assertCreated()
            ->assertJsonPath('content.data.method', 'shiprocket')
            ->assertJsonPath('content.data.status', 'dispatched')
            ->assertJsonPath('content.data.awb_number', 'AWB1234567')
            ->assertJsonPath('content.data.courier_name', 'Blue Dart')
            ->assertJsonPath('content.data.transport_charges', '612.50')
            ->assertJsonPath('content.data.tracking_url', ShiprocketGateway::TRACKING_URL.'AWB1234567')
            ->assertJsonPath('content.data.live_location', false)
            ->assertJsonPath('content.data.timeline.0.type', 'shiprocket_booked');

        $this->assertSame('processing', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(1, count($this->gateway->bookCalls));
    }

    public function test_an_order_is_booked_only_once(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->book($orderId)->assertCreated();
        $this->book($orderId)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'fulfilment_already_dispatched');
        $this->assertSame(1, count($this->gateway->bookCalls));
    }

    public function test_a_provider_failure_leaves_the_order_unfulfilled_and_retryable(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $this->gateway->bookResult = null;

        $this->book($orderId)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'shiprocket_request_failed');
        $this->assertSame(0, DB::table('drojio_wholesale_fulfilments')->count());

        $this->gateway->bookResult = ['awb' => 'AWB777', 'consignment_id' => 'AWB777', 'fee' => 100, 'courier_name' => 'Delhivery'];
        $this->book($orderId)->assertCreated()->assertJsonPath('content.data.awb_number', 'AWB777');
    }

    public function test_only_the_owning_seller_can_book_and_a_replayed_key_does_not_rebook(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);

        $this->book($orderId, [], $this->otherSellerToken)->assertNotFound();
        $this->assertSame([], $this->gateway->bookCalls);

        $headers = $this->sellerAuth() + ['Idempotency-Key' => 'sr-book-1'];
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/shiprocket/book", $this->parcel(), $headers)->assertCreated();
        $this->postJson("/api/v6/wholesale/orders/{$orderId}/shiprocket/book", $this->parcel(), $headers)->assertCreated()->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame(1, count($this->gateway->bookCalls));
    }

    public function test_courier_status_updates_move_the_fulfilment_and_the_order_forward_only(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $this->book($orderId)->assertCreated();

        event(new ShipmentStatusUpdated('AWB1234567', ShipmentStatus::PickedUp, (string) $orderId));
        $this->assertSame('in_transit', DB::table('drojio_wholesale_fulfilments')->where('order_id', $orderId)->value('status'));
        $this->assertSame('out_for_delivery', DB::table('orders')->where('id', $orderId)->value('order_status'));

        event(new ShipmentStatusUpdated('AWB1234567', ShipmentStatus::Delivered, (string) $orderId));
        $this->assertSame('delivered', DB::table('drojio_wholesale_fulfilments')->where('order_id', $orderId)->value('status'));
        $this->assertSame('delivered', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertNotNull(DB::table('drojio_wholesale_fulfilments')->where('order_id', $orderId)->value('delivered_at'));

        event(new ShipmentStatusUpdated('AWB1234567', ShipmentStatus::InTransit, (string) $orderId));
        $this->assertSame('delivered', DB::table('drojio_wholesale_fulfilments')->where('order_id', $orderId)->value('status'));
    }

    public function test_an_unknown_awb_or_unmapped_status_changes_nothing(): void
    {
        $orderId = $this->seedWholesaleOrder($this->buyer);
        $this->book($orderId)->assertCreated();

        $this->assertFalse(app(FulfilmentService::class)->syncCourierStatus('NOPE', 'delivered'));
        $this->assertFalse(app(FulfilmentService::class)->syncCourierStatus('AWB1234567', 'on_hold'));
        $this->assertSame('dispatched', DB::table('drojio_wholesale_fulfilments')->where('order_id', $orderId)->value('status'));
    }
}
