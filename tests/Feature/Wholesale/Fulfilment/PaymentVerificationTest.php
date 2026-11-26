<?php

namespace Tests\Feature\Wholesale\Fulfilment;

use App\Models\User;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Modules\Wholesale\app\Services\New\PaymentService;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsReceivables;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsWholesaleOrders;
use Tests\TestCase;

class PaymentVerificationTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsReceivables;
    use SeedsWholesaleOrders;

    private User $buyer;

    private int $orderId;

    private array $headers;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        Storage::fake('local');
        $this->enableFlag('wholesale_payment_verification');
        $this->seedWholesaleSettings(['advance_percent' => 30, 'max_receipt_mb' => 5]);
        [$this->sellerId, $this->sellerToken] = $this->seedSeller();
        $this->buyer = $this->seedBuyer();
        $this->orderId = $this->seedWholesaleOrder($this->buyer);
        $this->headers = $this->actingAsCustomer($this->buyer);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function submit(array $overrides = [], ?string $key = null): TestResponse
    {
        $payload = array_merge([
            'amount' => 1500, 'utr_reference' => 'UTR'.random_int(100000, 999999), 'payment_date' => now()->toDateString(),
            'receipt' => UploadedFile::fake()->create('receipt.pdf', 40, 'application/pdf'),
        ], $overrides);

        return $this->post("/api/v6/wholesale/orders/{$this->orderId}/payment-evidence", $payload, $this->headers + ['Accept' => 'application/json', 'Idempotency-Key' => $key ?? uniqid('pay', true)]);
    }

    private function order(): object
    {
        return DB::table('orders')->where('id', $this->orderId)->first();
    }

    public function test_the_plan_shows_advance_and_balance(): void
    {
        $this->getJson("/api/v6/wholesale/orders/{$this->orderId}/payment-plan", $this->headers)->assertOk()
            ->assertJsonPath('content.data.order_amount', 5000)
            ->assertJsonPath('content.data.remaining_balance', 5000)
            ->assertJsonPath('content.data.advance_required', 1500)
            ->assertJsonPath('content.data.advance_due', 1500)
            ->assertJsonCount(0, 'content.data.history');
    }

    public function test_evidence_is_stored_privately_as_pending_without_touching_the_order(): void
    {
        $response = $this->submit(['utr_reference' => 'utr-abc123'])->assertCreated();

        $response->assertJsonPath('content.data.status', 'pending')->assertJsonPath('content.data.utr_reference', 'UTR-ABC123');
        $this->assertStringNotContainsString('receipts', $response->getContent());
        $this->assertCount(1, Storage::disk('local')->allFiles("wholesale/receipts/{$this->orderId}"));
        $this->assertSame(0.0, (float) $this->order()->paid_amount);
        $this->getJson("/api/v6/wholesale/orders/{$this->orderId}/payment-plan", $this->headers)->assertJsonPath('content.data.pending_verification_amount', 1500)->assertJsonPath('content.data.submittable_amount', 3500);
    }

    public function test_the_evidence_is_validated_and_the_key_is_required(): void
    {
        $this->submit(['amount' => 0])->assertStatus(422);
        $this->submit(['utr_reference' => 'x'])->assertStatus(422);
        $this->submit(['payment_date' => now()->addDay()->toDateString()])->assertStatus(422);
        $this->submit(['receipt' => UploadedFile::fake()->create('virus.exe', 5)])->assertStatus(422);
        $this->post("/api/v6/wholesale/orders/{$this->orderId}/payment-evidence", ['amount' => 100], $this->headers + ['Accept' => 'application/json'])->assertStatus(422);
        $this->assertSame(0, DB::table('drojio_wholesale_payment_evidences')->count());
    }

    public function test_amounts_beyond_the_unsubmitted_balance_are_refused(): void
    {
        $this->submit(['amount' => 3000])->assertCreated();
        $this->submit(['amount' => 2500])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'amount_exceeds_balance');
        $this->submit(['amount' => 2000])->assertCreated();
    }

    public function test_a_utr_cannot_be_reused_unless_the_earlier_one_was_rejected(): void
    {
        $id = $this->submit(['utr_reference' => 'UTR-SAME-1', 'amount' => 100])->json('content.data.id');
        $this->submit(['utr_reference' => 'utr-same-1', 'amount' => 100])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'utr_already_used');

        app(PaymentService::class)->reject($id, 'Receipt is unreadable', 1);
        $this->submit(['utr_reference' => 'UTR-SAME-1', 'amount' => 100])->assertCreated();
    }

    public function test_a_replayed_submission_creates_one_record(): void
    {
        $this->submit(['utr_reference' => 'UTR-REPLAY-1'], 'pay-key-1')->assertCreated();
        $this->submit(['utr_reference' => 'UTR-REPLAY-1'], 'pay-key-1')->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, DB::table('drojio_wholesale_payment_evidences')->count());
    }

    public function test_approval_moves_money_onto_the_order_and_only_once(): void
    {
        $id = $this->submit(['amount' => 3000])->json('content.data.id');
        $service = app(PaymentService::class);

        $this->assertSame('amount_exceeds_balance', $service->approve($id, 3500, 1)['reason']);
        $this->assertTrue($service->approve($id, 2800, 1)['status']);
        $this->assertSame(2800.0, (float) $this->order()->paid_amount);
        $this->assertSame('unpaid', $this->order()->payment_status);
        $this->assertSame('evidence_already_reviewed', $service->approve($id, 100, 1)['reason']);
        $this->assertSame('evidence_already_reviewed', $service->reject($id, 'no', 1)['reason']);
        $this->assertSame(2800.0, (float) $this->order()->paid_amount);

        $second = $this->submit(['amount' => 2200])->json('content.data.id');
        $this->assertTrue($service->approve($second, 2200, 1)['status']);
        $this->assertSame('paid', $this->order()->payment_status);
        $this->submit(['amount' => 1])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_already_paid');
        $this->assertSame(2, DB::table('drojio_audit_logs')->where('action', 'wholesale_payment.approved')->count());
    }

    public function test_rejection_records_the_reason_and_shows_in_the_history(): void
    {
        $id = $this->submit()->json('content.data.id');
        app(PaymentService::class)->reject($id, 'Amount does not match the bank', 1);

        $this->getJson("/api/v6/wholesale/orders/{$this->orderId}/payment-plan", $this->headers)->assertOk()
            ->assertJsonPath('content.data.history.0.status', 'rejected')
            ->assertJsonPath('content.data.history.0.rejection_reason', 'Amount does not match the bank')
            ->assertJsonPath('content.data.pending_verification_amount', 0);
        $this->assertSame(0.0, (float) $this->order()->paid_amount);
    }

    public function test_cancelled_orders_and_other_buyers_are_refused(): void
    {
        DB::table('orders')->where('id', $this->orderId)->update(['order_status' => 'canceled']);
        $this->submit()->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_not_payable');

        $id = DB::table('drojio_wholesale_payment_evidences')->insertGetId(['order_id' => $this->orderId, 'customer_id' => $this->buyer->id, 'amount' => 10, 'utr_reference' => 'U-OWN-123', 'payment_date' => now(), 'receipt_path' => 'x', 'created_at' => now(), 'updated_at' => now()]);
        $this->actingAsCustomer($this->seedBuyer());
        $this->getJson("/api/v6/wholesale/orders/{$this->orderId}/payment-plan", $this->headers)->assertNotFound();
        $this->get("/api/v6/wholesale/orders/{$this->orderId}/payment-evidence/{$id}/receipt", $this->headers + ['Accept' => 'application/json'])->assertNotFound();
    }
}
