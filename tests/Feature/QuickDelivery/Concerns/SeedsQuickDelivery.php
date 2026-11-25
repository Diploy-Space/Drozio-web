<?php

namespace Tests\Feature\QuickDelivery\Concerns;

use App\Models\QuickInventory;
use App\Models\QuickStore;
use App\Models\User;
use App\Services\New\Platform\FeatureFlagService;
use Illuminate\Support\Facades\DB;
use Illuminate\Testing\TestResponse;

trait SeedsQuickDelivery
{
    private int $sellerId;

    private string $sellerToken;

    private QuickStore $store;

    private int $productId;

    private User $customer;

    private int $addressId;

    private function enableFlags(string ...$keys): void
    {
        $flags = app(FeatureFlagService::class);

        foreach ($keys as $key) {
            $flags->updateStatus($flags->findBy(['flag_key' => $key])->id, true);
        }
    }

    private function seedStoreAndProduct(): void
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

        $this->addressId = DB::table('shipping_addresses')->insertGetId([
            'customer_id' => $id, 'is_guest' => 0, 'contact_person_name' => 'Order Customer', 'address_type' => 'home',
            'address' => 'Gulshan 1, Dhaka', 'city' => 'Dhaka', 'zip' => '1212', 'country' => 'BD', 'phone' => '01712345678',
            'latitude' => '23.8103', 'longitude' => '90.4125', 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    private function placeQuickOrder(array $headers, int $quantity = 1): int
    {
        $this->postJson('/api/v6/quick/cart/items', ['store_id' => $this->store->id, 'product_id' => $this->productId, 'quantity' => $quantity], $headers)->assertOk();

        return $this->postJson('/api/v6/quick/orders', [
            'address_id' => $this->addressId, 'payment_method' => 'cash_on_delivery',
        ], $headers + ['Idempotency-Key' => 'place-'.uniqid().'-key'])->assertOk()->json('content.data.order_id');
    }

    private function vendorAction(int $orderId, string $action): TestResponse
    {
        return $this->postJson("/api/v6/drojio/vendor/quick/orders/{$orderId}/{$action}", [], ['Authorization' => 'Bearer '.$this->sellerToken]);
    }

    private function seedRider(float $latitude, float $longitude, array $overrides = []): array
    {
        $token = str_repeat('r', 40).uniqid();
        $id = DB::table('delivery_men')->insertGetId($overrides + [
            'f_name' => 'Rider', 'l_name' => (string) random_int(100, 999), 'phone' => '018'.random_int(10000000, 99999999),
            'password' => 'x', 'is_active' => 1, 'is_online' => 1, 'quick_enabled' => 1, 'quick_capacity' => 1,
            'auth_token' => $token, 'last_latitude' => $latitude, 'last_longitude' => $longitude, 'last_location_at' => now(),
            'created_at' => now(), 'updated_at' => now(),
        ]);

        return ['id' => $id, 'headers' => ['Authorization' => 'Bearer '.$token]];
    }
}
