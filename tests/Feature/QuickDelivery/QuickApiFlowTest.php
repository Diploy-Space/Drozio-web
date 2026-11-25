<?php

namespace Tests\Feature\QuickDelivery;

use App\Models\QuickInventory;
use App\Models\QuickOrderMeta;
use App\Models\User;
use App\Models\QuickStore;
use App\Services\New\Platform\FeatureFlagService;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\TestCase;

class QuickApiFlowTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;

    private const DHAKA = ['latitude' => 23.8103, 'longitude' => 90.4125];

    private string $sellerToken;

    private int $sellerId;

    private QuickStore $store;

    private int $productId;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->setFlag(true);
        $this->seedStore();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function setFlag(bool $enabled): void
    {
        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'quick_delivery'])->id, $enabled);
    }

    private function seedStore(): void
    {
        $this->sellerToken = str_repeat('a', 40).uniqid();
        $this->sellerId = DB::table('sellers')->insertGetId([
            'f_name' => 'Quick', 'l_name' => 'Vendor', 'phone' => '01712345678', 'email' => 'q'.uniqid().'@example.test',
            'password' => 'x', 'status' => 'approved', 'auth_token' => $this->sellerToken, 'created_at' => now(), 'updated_at' => now(),
        ]);

        $shopId = DB::table('shops')->insertGetId([
            'seller_id' => $this->sellerId, 'author_type' => 'vendor', 'name' => 'Quick Shop', 'address' => 'Gulshan',
            'contact' => '01712345678', 'image' => 'def.png', 'banner' => 'def.png', 'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->store = QuickStore::query()->create([
            'shop_id' => $shopId, 'latitude' => 23.8150, 'longitude' => 90.4150, 'is_enabled' => true,
            'is_accepting_orders' => true, 'opens_at' => '00:00:00', 'closes_at' => '23:59:59', 'prep_time_minutes' => 10,
        ]);

        $this->productId = DB::table('products')->insertGetId([
            'business_module' => 'retail', 'added_by' => 'seller', 'user_id' => $this->sellerId, 'name' => 'Test Milk',
            'slug' => 'test-milk-'.uniqid(), 'product_type' => 'physical', 'unit_price' => 80,
            'current_stock' => 50, 'minimum_order_qty' => 1, 'status' => 1, 'request_status' => 1, 'discount' => 0,
            'discount_type' => 'flat', 'tax' => 0, 'category_ids' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);

        QuickInventory::query()->create(['quick_store_id' => $this->store->id, 'product_id' => $this->productId, 'stock_quantity' => 10, 'is_active' => true]);
    }

    public function test_serviceability_finds_a_nearby_open_store_and_reports_an_estimate(): void
    {
        $response = $this->postJson('/api/v6/quick/serviceability', self::DHAKA)->assertOk();

        $this->assertTrue($response->json('content.data.serviceable'));
        $this->assertSame($this->store->id, $response->json('content.data.nearest_store.id'));
        $this->assertArrayHasKey('estimated_minutes', $response->json('content.data.nearest_store.delivery'));
        $this->assertArrayHasKey('target_minutes', $response->json('content.data.nearest_store.delivery'));
    }

    public function test_a_location_outside_the_radius_is_not_serviceable(): void
    {
        $this->postJson('/api/v6/quick/serviceability', ['latitude' => 23.95, 'longitude' => 90.60])
            ->assertOk()
            ->assertJsonPath('content.data.serviceable', false);
    }

    public function test_a_disabled_store_is_never_returned(): void
    {
        $this->store->update(['is_enabled' => false]);

        $this->postJson('/api/v6/quick/serviceability', self::DHAKA)->assertJsonPath('content.data.serviceable', false);
        $this->getJson('/api/v6/quick/stores/'.$this->store->id)->assertNotFound();
    }

    public function test_the_whole_family_is_gated_by_the_feature_flag(): void
    {
        $this->setFlag(false);

        $this->postJson('/api/v6/quick/serviceability', self::DHAKA)->assertForbidden()->assertJsonPath('errors.0.error_code', 'feature_disabled');
    }

    public function test_the_serviceability_request_needs_coordinates_or_a_pincode(): void
    {
        $this->postJson('/api/v6/quick/serviceability', [])->assertStatus(422);
    }

    public function test_store_products_and_product_detail_expose_live_availability(): void
    {
        $products = $this->getJson('/api/v6/quick/stores/'.$this->store->id.'/products')->assertOk();

        $this->assertSame($this->productId, $products->json('content.data.0.id'));
        $this->assertSame(10, $products->json('content.data.0.quick.available_quantity'));

        $this->getJson('/api/v6/quick/products/'.$this->productId.'?store_id='.$this->store->id)
            ->assertOk()
            ->assertJsonPath('content.data.quick.store_id', $this->store->id);
    }

    public function test_fully_reserved_stock_hides_the_product(): void
    {
        QuickInventory::query()->where('quick_store_id', $this->store->id)->update(['reserved_quantity' => 10]);

        $this->getJson('/api/v6/quick/stores/'.$this->store->id.'/products')->assertOk()->assertJsonCount(0, 'content.data');
        $this->getJson('/api/v6/quick/products/'.$this->productId)->assertNotFound();
    }

    public function test_the_cart_requires_a_logged_in_customer(): void
    {
        $this->getJson('/api/v6/quick/cart')->assertUnauthorized();
    }

    private function seedPlacedOrder(): int
    {
        $orderId = random_int(9_000_000, 9_900_000);
        DB::table('orders')->insert([
            'id' => $orderId, 'customer_id' => '1', 'seller_id' => $this->sellerId, 'seller_is' => 'seller', 'order_amount' => 100,
            'payment_status' => 'unpaid', 'order_status' => 'pending', 'order_group_id' => 'q-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);
        app(QuickOrderMetaService::class)->create(['order_id' => $orderId, 'quick_store_id' => $this->store->id, 'estimated_minutes' => 20, 'target_minutes' => 30]);

        return $orderId;
    }

    public function test_a_vendor_can_accept_their_own_order_and_the_action_is_idempotent(): void
    {
        $orderId = $this->seedPlacedOrder();
        $headers = ['Authorization' => 'Bearer '.$this->sellerToken, 'Idempotency-Key' => 'accept-'.$orderId.'-aaaa'];

        $first = $this->postJson("/api/v6/drojio/vendor/quick/orders/{$orderId}/accept", [], $headers)->assertOk();
        $replay = $this->postJson("/api/v6/drojio/vendor/quick/orders/{$orderId}/accept", [], $headers)->assertOk();

        $this->assertSame('accepted', $first->json('content.data.status'));
        $replay->assertHeader('Idempotent-Replayed', 'true');
        $this->assertSame('accepted', QuickOrderMeta::query()->where('order_id', $orderId)->value('status'));
    }

    public function test_a_vendor_cannot_act_on_another_stores_order(): void
    {
        $orderId = $this->seedPlacedOrder();
        $otherToken = str_repeat('b', 40).uniqid();
        $otherSeller = DB::table('sellers')->insertGetId([
            'f_name' => 'Other', 'l_name' => 'Vendor', 'phone' => '01800000000', 'email' => 'o'.uniqid().'@example.test',
            'password' => 'x', 'status' => 'approved', 'auth_token' => $otherToken, 'created_at' => now(), 'updated_at' => now(),
        ]);
        $otherShop = DB::table('shops')->insertGetId([
            'seller_id' => $otherSeller, 'author_type' => 'vendor', 'name' => 'Other Shop', 'address' => 'Banani',
            'contact' => '01800000000', 'image' => 'def.png', 'banner' => 'def.png', 'created_at' => now(), 'updated_at' => now(),
        ]);
        QuickStore::query()->create(['shop_id' => $otherShop, 'latitude' => 23.8, 'longitude' => 90.4, 'is_enabled' => true]);

        $this->postJson("/api/v6/drojio/vendor/quick/orders/{$orderId}/accept", [], ['Authorization' => 'Bearer '.$otherToken])->assertNotFound();
        $this->assertSame('placed', QuickOrderMeta::query()->where('order_id', $orderId)->value('status'));
    }

    public function test_rejecting_needs_a_reason_and_skipping_a_step_is_refused(): void
    {
        $orderId = $this->seedPlacedOrder();
        $headers = ['Authorization' => 'Bearer '.$this->sellerToken];

        $this->postJson("/api/v6/drojio/vendor/quick/orders/{$orderId}/reject", [], $headers)->assertStatus(422);
        $this->postJson("/api/v6/drojio/vendor/quick/orders/{$orderId}/ready", [], $headers)->assertStatus(422);
    }

    public function test_a_vendor_only_changes_their_own_settings_fields(): void
    {
        $this->putJson('/api/v6/drojio/vendor/quick/settings', ['prep_time_minutes' => 20, 'is_enabled' => false, 'radius_km' => 40], ['Authorization' => 'Bearer '.$this->sellerToken])->assertOk();

        $store = $this->store->fresh();
        $this->assertSame(20, $store->prep_time_minutes);
        $this->assertTrue($store->is_enabled);
        $this->assertNull($store->radius_km);
    }

    private function seedCustomer(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Cart Customer', 'f_name' => 'Cart', 'l_name' => 'Customer', 'phone' => '017'.random_int(10000000, 99999999),
            'email' => 'c'.uniqid().'@example.test', 'password' => 'x', 'is_active' => 1, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    private function addToCart(array $headers, int $quantity): TestResponse
    {
        return $this->postJson('/api/v6/quick/cart/items', ['store_id' => $this->store->id, 'product_id' => $this->productId, 'quantity' => $quantity], $headers);
    }

    public function test_a_customer_can_build_a_cart_and_get_a_server_calculated_quote(): void
    {
        $headers = $this->actingAsCustomer($this->seedCustomer());

        $this->addToCart($headers, 2)->assertOk()->assertJsonPath('content.data.item_count', 2);
        $this->addToCart($headers, 1)->assertOk()->assertJsonPath('content.data.item_count', 3);

        $quote = $this->postJson('/api/v6/quick/checkout/quote', self::DHAKA, $headers)->assertOk();

        $this->assertTrue($quote->json('content.data.can_place_order'));
        $this->assertSame('240.00', $quote->json('content.data.subtotal'));
        $this->assertSame('240.00', $quote->json('content.data.total'));
        $this->assertArrayHasKey('estimated_minutes', $quote->json('content.data.delivery'));
    }

    public function test_the_cart_cannot_exceed_available_store_stock(): void
    {
        $headers = $this->actingAsCustomer($this->seedCustomer());

        $this->addToCart($headers, 11)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'stock_limited');
    }

    public function test_a_quote_for_a_far_location_cannot_place_an_order(): void
    {
        $headers = $this->actingAsCustomer($this->seedCustomer());
        $this->addToCart($headers, 1)->assertOk();

        $quote = $this->postJson('/api/v6/quick/checkout/quote', ['latitude' => 23.95, 'longitude' => 90.60], $headers)->assertOk();

        $this->assertFalse($quote->json('content.data.serviceable'));
        $this->assertFalse($quote->json('content.data.can_place_order'));
    }

    public function test_a_customer_cannot_touch_another_customers_cart_items(): void
    {
        $owner = $this->actingAsCustomer($this->seedCustomer());
        $itemId = $this->addToCart($owner, 1)->json('content.data.items.0.item_id');

        $intruder = $this->actingAsCustomer($this->seedCustomer());

        $this->patchJson("/api/v6/quick/cart/items/{$itemId}", ['quantity' => 5], $intruder)->assertStatus(422);
        $this->deleteJson("/api/v6/quick/cart/items/{$itemId}", [], $intruder)->assertNotFound();
        $this->assertSame(1, (int) DB::table('drojio_quick_cart_items')->where('id', $itemId)->value('quantity'));
    }

    public function test_a_customer_can_update_and_remove_their_own_item(): void
    {
        $headers = $this->actingAsCustomer($this->seedCustomer());
        $itemId = $this->addToCart($headers, 1)->json('content.data.items.0.item_id');

        $this->patchJson("/api/v6/quick/cart/items/{$itemId}", ['quantity' => 4], $headers)->assertOk()->assertJsonPath('content.data.item_count', 4);
        $this->deleteJson("/api/v6/quick/cart/items/{$itemId}", [], $headers)->assertNoContent();
        $this->getJson('/api/v6/quick/cart', $headers)->assertOk()->assertJsonCount(0, 'content.data.items');
    }
}
