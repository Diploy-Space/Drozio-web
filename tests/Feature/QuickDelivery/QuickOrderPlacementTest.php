<?php

namespace Tests\Feature\QuickDelivery;

use App\Models\QuickInventory;
use App\Models\QuickStore;
use App\Models\User;
use App\Services\New\Platform\FeatureFlagService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\TestCase;

class QuickOrderPlacementTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;

    private int $sellerId;

    private QuickStore $store;

    private int $productId;

    private User $customer;

    private int $addressId;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();

        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'quick_delivery'])->id, true);

        $this->seedStoreAndProduct();
        $this->customer = $this->seedCustomer();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function seedStoreAndProduct(): void
    {
        $this->sellerId = DB::table('sellers')->insertGetId([
            'f_name' => 'Quick', 'l_name' => 'Vendor', 'phone' => '01712345678', 'email' => 'q'.uniqid().'@example.test',
            'password' => 'x', 'status' => 'approved', 'auth_token' => str_repeat('a', 40).uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        $shopId = DB::table('shops')->insertGetId([
            'seller_id' => $this->sellerId, 'author_type' => 'vendor', 'name' => 'Quick Shop', 'address' => 'Gulshan',
            'contact' => '01712345678', 'image' => 'def.png', 'banner' => 'def.png', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->store = QuickStore::query()->create([
            'shop_id' => $shopId, 'latitude' => 23.8150, 'longitude' => 90.4150, 'is_enabled' => true,
            'opens_at' => '00:00:00', 'closes_at' => '23:59:59', 'prep_time_minutes' => 10,
        ]);

        $this->productId = DB::table('products')->insertGetId([
            'business_module' => 'retail', 'added_by' => 'seller', 'user_id' => $this->sellerId, 'name' => 'Test Milk',
            'slug' => 'test-milk-'.uniqid(), 'product_type' => 'physical', 'unit_price' => 80, 'current_stock' => 50,
            'minimum_order_qty' => 1, 'status' => 1, 'request_status' => 1, 'discount' => 0, 'discount_type' => 'flat',
            'tax' => 0, 'category_ids' => '[]', 'thumbnail' => 'def.png', 'created_at' => now(), 'updated_at' => now(),
        ]);

        QuickInventory::query()->create(['quick_store_id' => $this->store->id, 'product_id' => $this->productId, 'stock_quantity' => 10, 'is_active' => true]);
    }

    private function seedCustomer(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Order Customer', 'f_name' => 'Order', 'l_name' => 'Customer', 'phone' => '017'.random_int(10000000, 99999999),
            'email' => 'c'.uniqid().'@example.test', 'password' => 'x', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->addressId = $this->seedAddress($id, '23.8103', '90.4125');

        return User::query()->findOrFail($id);
    }

    private function seedAddress(int $customerId, ?string $latitude, ?string $longitude): int
    {
        return DB::table('shipping_addresses')->insertGetId([
            'customer_id' => $customerId, 'is_guest' => 0, 'contact_person_name' => 'Order Customer', 'address_type' => 'home',
            'address' => 'Gulshan 1, Dhaka', 'city' => 'Dhaka', 'zip' => '1212', 'country' => 'BD', 'phone' => '01712345678',
            'latitude' => $latitude, 'longitude' => $longitude, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function fillCart(array $headers, int $quantity = 2): void
    {
        $this->postJson('/api/v6/quick/cart/items', ['store_id' => $this->store->id, 'product_id' => $this->productId, 'quantity' => $quantity], $headers)->assertOk();
    }

    private function place(array $headers, ?int $addressId = null, string $key = null): TestResponse
    {
        return $this->postJson('/api/v6/quick/orders', [
            'address_id' => $addressId ?? $this->addressId, 'payment_method' => 'cash_on_delivery', 'order_note' => 'Ring the bell',
        ], $headers + ['Idempotency-Key' => $key ?? 'place-'.uniqid().'-key']);
    }

    public function test_placing_creates_a_real_retail_order_reserves_stock_and_clears_the_cart(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 2);

        $response = $this->place($headers)->assertOk();
        $orderId = $response->json('content.data.order_id');

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertSame((string) $this->customer->id, (string) $order->customer_id);
        $this->assertSame($this->sellerId, (int) $order->seller_id);
        $this->assertSame('retail', $order->business_module);
        $this->assertSame('pending', $order->order_status);
        $this->assertSame('cash_on_delivery', $order->payment_method);
        $this->assertEqualsWithDelta(160.0, (float) $order->order_amount, 0.01);
        $this->assertSame(1, DB::table('order_details')->where('order_id', $orderId)->count());

        $this->assertSame(48, (int) DB::table('products')->where('id', $this->productId)->value('current_stock'));
        $this->assertSame('placed', DB::table('drojio_quick_order_meta')->where('order_id', $orderId)->value('status'));
        $this->assertSame(2, (int) DB::table('drojio_quick_inventory')->where('product_id', $this->productId)->value('reserved_quantity'));
        $this->assertSame('held', DB::table('drojio_quick_reservations')->where('order_id', $orderId)->value('status'));
        $this->assertSame(0, DB::table('drojio_quick_carts')->where('customer_id', $this->customer->id)->count());
        $this->assertSame(0, DB::table('carts')->where('customer_id', $this->customer->id)->where('cart_group_id', 'like', '%-quick-%')->count());
    }

    public function test_the_delivery_fee_is_charged_as_shipping(): void
    {
        DB::table('drojio_service_zones')->insert([
            'id' => 7001, 'name' => 'Fee zone', 'is_active' => 1, 'radius_km' => 5, 'opens_at' => '00:00:00', 'closes_at' => '23:59:59',
            'timezone' => 'UTC', 'delivery_target_minutes' => 30, 'minutes_per_km' => 4, 'rider_buffer_minutes' => 5,
            'base_fee' => 25, 'per_km_fee' => 0, 'min_order_amount' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $this->store->update(['service_zone_id' => 7001]);

        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);
        $orderId = $this->place($headers)->assertOk()->json('content.data.order_id');

        $order = DB::table('orders')->where('id', $orderId)->first();
        $this->assertEqualsWithDelta(25.0, (float) $order->shipping_cost, 0.01);
        $this->assertEqualsWithDelta(105.0, (float) $order->order_amount, 0.01);
        $this->assertEqualsWithDelta(25.0, (float) DB::table('drojio_quick_order_meta')->where('order_id', $orderId)->value('delivery_fee'), 0.01);
    }

    public function test_the_customers_own_retail_cart_is_untouched(): void
    {
        $retailGroup = $this->customer->id.'-retail-'.uniqid();
        DB::table('carts')->insert([
            'business_module' => 'retail', 'customer_id' => $this->customer->id, 'cart_group_id' => $retailGroup, 'product_id' => $this->productId,
            'product_type' => 'physical', 'quantity' => 5, 'price' => 80, 'discount' => 0, 'is_checked' => 1, 'slug' => 'x', 'name' => 'Test Milk',
            'seller_id' => $this->sellerId, 'seller_is' => 'seller', 'shipping_cost' => 0, 'shipping_type' => '', 'is_guest' => 0,
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);
        $this->place($headers)->assertOk();

        $retail = DB::table('carts')->where('cart_group_id', $retailGroup)->first();
        $this->assertNotNull($retail);
        $this->assertSame(5, (int) $retail->quantity);
        $this->assertSame(1, (int) $retail->is_checked);
        $this->assertSame(1, DB::table('orders')->where('customer_id', (string) $this->customer->id)->count());
    }

    public function test_the_same_idempotency_key_places_only_one_order(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);

        $first = $this->place($headers, null, 'same-key-12345')->assertOk();
        $replay = $this->place($headers, null, 'same-key-12345')->assertOk();

        $replay->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame($first->json('content.data.order_id'), $replay->json('content.data.order_id'));
        $this->assertSame(1, DB::table('drojio_quick_order_meta')->count());
    }

    public function test_an_idempotency_key_is_required_to_place(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);

        $this->postJson('/api/v6/quick/orders', ['address_id' => $this->addressId, 'payment_method' => 'cash_on_delivery'], $headers)->assertStatus(422);
    }

    public function test_another_customers_address_cannot_be_used(): void
    {
        $other = $this->seedCustomer();
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);

        $this->place($headers, $this->addressId + 100000)->assertNotFound();
        $otherAddress = (int) DB::table('shipping_addresses')->where('customer_id', $other->id)->value('id');
        $this->place($headers, $otherAddress)->assertNotFound();
        $this->assertSame(0, DB::table('drojio_quick_order_meta')->count());
    }

    public function test_an_address_without_a_location_is_refused(): void
    {
        $noLocation = $this->seedAddress($this->customer->id, null, null);
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);

        $this->place($headers, $noLocation)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'address_has_no_location');
    }

    public function test_an_address_outside_the_radius_is_refused_and_nothing_is_reserved(): void
    {
        $far = $this->seedAddress($this->customer->id, '23.95', '90.60');
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);

        $this->place($headers, $far)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'cart_cannot_be_placed');
        $this->assertSame(0, (int) DB::table('drojio_quick_inventory')->where('product_id', $this->productId)->value('reserved_quantity'));
    }

    public function test_stock_taken_by_someone_else_after_the_cart_was_built_blocks_the_order(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 3);
        QuickInventory::query()->where('product_id', $this->productId)->update(['reserved_quantity' => 9]);

        $this->place($headers)->assertStatus(422);
        $this->assertSame(0, DB::table('drojio_quick_order_meta')->count());
    }

    public function test_the_customer_can_read_their_order_and_timeline_but_not_anothers(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);
        $orderId = $this->place($headers)->assertOk()->json('content.data.order_id');

        $this->getJson("/api/v6/quick/orders/{$orderId}", $headers)->assertOk()->assertJsonPath('content.data.status', 'placed');
        $this->getJson('/api/v6/quick/orders', $headers)->assertOk()->assertJsonPath('content.data.0.order_id', $orderId);
        $timeline = $this->getJson("/api/v6/quick/orders/{$orderId}/timeline", $headers)->assertOk();
        $this->assertSame('order_placed', $timeline->json('content.data.0.event'));

        $stranger = $this->actingAsCustomer($this->seedCustomer());
        $this->getJson("/api/v6/quick/orders/{$orderId}", $stranger)->assertNotFound();
        $this->getJson("/api/v6/quick/orders/{$orderId}/timeline", $stranger)->assertNotFound();
        $this->postJson("/api/v6/quick/orders/{$orderId}/cancel", [], $stranger)->assertNotFound();
        $this->getJson('/api/v6/quick/orders', $stranger)->assertOk()->assertJsonCount(0, 'content.data');
    }

    public function test_cancelling_restores_product_stock_releases_the_reservation_and_cancels_the_core_order(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 2);
        $orderId = $this->place($headers)->assertOk()->json('content.data.order_id');
        $this->assertSame(48, (int) DB::table('products')->where('id', $this->productId)->value('current_stock'));

        $this->postJson("/api/v6/quick/orders/{$orderId}/cancel", ['reason' => 'Changed my mind'], $headers + ['Idempotency-Key' => 'cancel-'.$orderId.'-xxxx'])
            ->assertOk()
            ->assertJsonPath('content.data.status', 'cancelled');

        $this->assertSame('canceled', DB::table('orders')->where('id', $orderId)->value('order_status'));
        $this->assertSame(50, (int) DB::table('products')->where('id', $this->productId)->value('current_stock'));
        $this->assertSame(0, (int) DB::table('drojio_quick_inventory')->where('product_id', $this->productId)->value('reserved_quantity'));
        $this->assertSame('released', DB::table('drojio_quick_reservations')->where('order_id', $orderId)->value('status'));
    }

    public function test_a_ready_order_can_no_longer_be_cancelled_by_the_customer(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);
        $orderId = $this->place($headers)->assertOk()->json('content.data.order_id');
        DB::table('drojio_quick_order_meta')->where('order_id', $orderId)->update(['status' => 'ready']);

        $this->postJson("/api/v6/quick/orders/{$orderId}/cancel", [], $headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'quick_order_not_cancellable');
        $this->assertNotSame('canceled', DB::table('orders')->where('id', $orderId)->value('order_status'));
    }

    public function test_vendor_acceptance_confirms_the_core_order(): void
    {
        $headers = $this->actingAsCustomer($this->customer);
        $this->fillCart($headers, 1);
        $orderId = $this->place($headers)->assertOk()->json('content.data.order_id');

        $token = DB::table('sellers')->where('id', $this->sellerId)->value('auth_token');
        $this->postJson("/api/v6/drojio/vendor/quick/orders/{$orderId}/accept", [], ['Authorization' => 'Bearer '.$token])->assertOk();

        $this->assertSame('confirmed', DB::table('orders')->where('id', $orderId)->value('order_status'));
    }
}
