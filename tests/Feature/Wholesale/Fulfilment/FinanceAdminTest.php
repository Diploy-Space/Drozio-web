<?php

namespace Tests\Feature\Wholesale\Fulfilment;

use App\Models\Admin;
use App\Utils\Helpers;
use App\View\Composers\WebConfigComposer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\View;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsReceivables;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsWholesaleOrders;
use Tests\TestCase;

class FinanceAdminTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsReceivables;
    use SeedsWholesaleOrders;

    private Admin $admin;

    private int $orderId;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        Storage::fake('local');
        Paginator::useBootstrap();
        Helpers::currency_load();
        View::share('language', getWebConfig(name: 'language') ?? []);
        View::composer('*', WebConfigComposer::class);
        [$this->sellerId] = $this->seedSeller();
        $this->orderId = $this->seedWholesaleOrder($this->seedBuyer());
        $this->admin = $this->requireFixture(Admin::query()->find(1), 'super admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function asAdmin(): static
    {
        return $this->actingAs($this->admin, 'admin');
    }

    private function seedEvidence(string $utr = 'UTR-ADMIN-1'): int
    {
        Storage::disk('local')->put('wholesale/receipts/r.pdf', 'pdf');

        return DB::table('drojio_wholesale_payment_evidences')->insertGetId([
            'order_id' => $this->orderId, 'customer_id' => 1, 'amount' => 1000, 'utr_reference' => $utr, 'payment_date' => now(),
            'receipt_path' => 'wholesale/receipts/r.pdf', 'created_at' => now(), 'updated_at' => now(),
        ]);
    }

    private function seedGrn(string $status = 'submitted'): int
    {
        $id = DB::table('drojio_wholesale_grns')->insertGetId([
            'grn_number' => 'GRN-TEST-'.uniqid(), 'order_id' => $this->orderId, 'customer_id' => 1, 'seller_id' => $this->sellerId,
            'status' => $status, 'receiver_name' => 'Suresh', 'receiver_phone' => '9811122233', 'created_at' => now(), 'updated_at' => now(),
        ]);
        DB::table('drojio_wholesale_grn_items')->insert(['grn_id' => $id, 'order_detail_id' => 1, 'dispatched_qty' => 5, 'received_qty' => 4, 'accepted_qty' => 4, 'shortage_qty' => 1, 'created_at' => now(), 'updated_at' => now()]);

        return $id;
    }

    public function test_the_finance_and_goods_receipt_screens_render(): void
    {
        $this->seedEvidence();
        $grnId = $this->seedGrn();

        $this->asAdmin()->get(route('admin.wholesale.fulfilment.payments.index'))->assertOk()->assertSee('UTR-ADMIN-1');
        $this->asAdmin()->get(route('admin.wholesale.fulfilment.grns.index'))->assertOk()->assertSee('GRN-TEST-');
        $this->asAdmin()->get(route('admin.wholesale.fulfilment.grns.show', $grnId))->assertOk()->assertSee('Suresh');
        $this->asAdmin()->get(route('admin.wholesale.fulfilment.grns.show', 999999))->assertNotFound();

        auth('admin')->logout();
        $this->get(route('admin.wholesale.fulfilment.payments.index'))->assertRedirect();
    }

    public function test_finance_can_view_the_receipt_and_approve_or_reject(): void
    {
        $id = $this->seedEvidence();

        $this->asAdmin()->get(route('admin.wholesale.fulfilment.payments.receipt', $id))->assertOk();
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.payments.approve', $id), [])->assertSessionHasErrors('approved_amount');
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.payments.approve', $id), ['approved_amount' => 900])->assertRedirect();
        $this->assertSame(900.0, (float) DB::table('orders')->where('id', $this->orderId)->value('paid_amount'));

        $second = $this->seedEvidence('UTR-ADMIN-2');
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.payments.reject', $second), [])->assertSessionHasErrors('reason');
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.payments.reject', $second), ['reason' => 'No such transfer'])->assertRedirect();
        $this->assertSame('rejected', DB::table('drojio_wholesale_payment_evidences')->where('id', $second)->value('status'));
    }

    public function test_the_admin_verifies_a_receipt_and_resolves_a_dispute_over_http(): void
    {
        $grnId = $this->seedGrn();

        $this->asAdmin()->post(route('admin.wholesale.fulfilment.grns.verify', $grnId), ['note' => 'Checked'])->assertRedirect();
        $this->assertSame('verified', DB::table('drojio_wholesale_grns')->where('id', $grnId)->value('status'));

        $disputed = $this->seedGrn('disputed');
        DB::table('drojio_wholesale_grn_disputes')->insert(['grn_id' => $disputed, 'customer_id' => 1, 'reason' => 'Cartons were crushed', 'created_at' => now(), 'updated_at' => now()]);

        $url = route('admin.wholesale.fulfilment.grns.resolve', $disputed);
        $this->asAdmin()->post($url, ['decision' => 'uphold', 'note' => 'Agreed'])->assertSessionHasErrors('adjustment_reference');
        $this->asAdmin()->post($url, ['decision' => 'uphold', 'note' => 'Agreed', 'adjustment_reference' => 'CN-5'])->assertRedirect();
        $this->assertSame('CN-5', DB::table('drojio_wholesale_grns')->where('id', $disputed)->value('adjustment_reference'));
    }
}
