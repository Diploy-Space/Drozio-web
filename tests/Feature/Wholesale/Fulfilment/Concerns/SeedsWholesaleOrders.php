<?php

namespace Tests\Feature\Wholesale\Fulfilment\Concerns;

use App\Models\User;
use App\Services\New\Platform\FeatureFlagService;
use Illuminate\Support\Facades\DB;
use Modules\Wholesale\app\Services\New\SettingsService;

trait SeedsWholesaleOrders
{
    private int $sellerId;

    private string $sellerToken;

    private int $otherSellerId;

    private string $otherSellerToken;

    private function enableWholesaleFlag(): void
    {
        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'wholesale_fulfilment'])->id, true);
    }

    private function seedWholesaleSettings(array $overrides = []): void
    {
        app(SettingsService::class)->save(array_merge([
            'enabled_methods' => ['local_transport', 'shiprocket', 'warehouse_pickup'],
            'pickup_hold_days' => 7,
            'warehouse_name' => 'Central Warehouse',
            'warehouse_address' => '12 Industrial Road, Pune',
            'warehouse_phone' => '9876543210',
            'max_dispatch_document_mb' => 5,
        ], $overrides));
    }

    private function seedSeller(): array
    {
        $token = str_repeat('w', 40).uniqid();
        $id = DB::table('sellers')->insertGetId([
            'f_name' => 'Wholesale', 'l_name' => 'Seller', 'phone' => '017'.random_int(10000000, 99999999), 'email' => 'w'.uniqid().'@example.test',
            'password' => 'x', 'status' => 'approved', 'auth_token' => $token, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, $token];
    }

    private function seedBuyer(): User
    {
        $id = DB::table('users')->insertGetId([
            'name' => 'Buyer', 'f_name' => 'Buyer', 'l_name' => 'One', 'phone' => '017'.random_int(10000000, 99999999),
            'email' => 'b'.uniqid().'@example.test', 'password' => 'x', 'is_active' => 1, 'wallet_balance' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return User::query()->findOrFail($id);
    }

    private function seedWholesaleOrder(User $buyer, ?int $sellerId = null, string $status = 'confirmed', string $module = 'wholesale'): int
    {
        $orderId = random_int(8_000_000, 8_900_000);

        DB::table('orders')->insert([
            'id' => $orderId, 'business_module' => $module, 'customer_id' => (string) $buyer->id, 'is_guest' => 0,
            'seller_id' => $sellerId ?? $this->sellerId, 'seller_is' => 'seller', 'order_amount' => 5000, 'payment_status' => 'unpaid',
            'order_status' => $status, 'order_group_id' => 'wh-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return $orderId;
    }

    private function sellerAuth(?string $token = null): array
    {
        return ['Authorization' => 'Bearer '.($token ?? $this->sellerToken)];
    }

    private function dispatchPayload(array $overrides = []): array
    {
        return array_merge([
            'transporter_name' => 'Speedy Roadways',
            'driver_name' => 'Ramesh Kumar',
            'driver_phone' => '9812345678',
            'vehicle_number' => 'mh12ab1234',
            'lr_number' => 'LR-7788',
            'dispatch_date' => now()->toDateString(),
            'expected_delivery_date' => now()->addDays(3)->toDateString(),
            'transport_charges' => 1200,
        ], $overrides);
    }
}
