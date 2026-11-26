<?php

namespace Tests\Feature\Wholesale\Fulfilment\Concerns;

use App\Services\New\Platform\FeatureFlagService;
use Illuminate\Support\Facades\DB;

trait SeedsReceivables
{
    private function enableFlag(string $key): void
    {
        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => $key])->id, true);
    }

    private function seedLine(int $orderId, int $qty = 100): int
    {
        return DB::table('order_details')->insertGetId([
            'order_id' => $orderId, 'product_id' => 1, 'seller_id' => $this->sellerId, 'qty' => $qty, 'price' => 50,
            'discount' => 0, 'tax' => 0, 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedDispatch(int $orderId, string $status = 'dispatched'): void
    {
        DB::table('drojio_wholesale_fulfilments')->insert([
            'order_id' => $orderId, 'seller_id' => $this->sellerId, 'method' => 'local_transport', 'status' => $status,
            'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function line(int $detailId, array $overrides = []): array
    {
        return array_merge(['order_detail_id' => $detailId, 'dispatched_qty' => 40, 'received_qty' => 38, 'accepted_qty' => 35, 'damaged_qty' => 2, 'rejected_qty' => 1], $overrides);
    }

    private function grnPayload(array $items, array $overrides = []): array
    {
        return array_merge(['receiver_name' => 'Suresh Rao', 'receiver_phone' => '9811122233', 'warehouse_name' => 'Buyer Depot', 'items' => $items], $overrides);
    }
}
