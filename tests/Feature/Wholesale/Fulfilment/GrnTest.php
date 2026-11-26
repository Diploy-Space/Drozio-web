<?php

namespace Tests\Feature\Wholesale\Fulfilment;

use App\Models\User;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Modules\Wholesale\app\Models\Grn;
use Modules\Wholesale\app\Services\New\GrnService;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsReceivables;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsWholesaleOrders;
use Tests\TestCase;

class GrnTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsReceivables;
    use SeedsWholesaleOrders;

    private User $buyer;

    private int $orderId;

    private int $detailId;

    private array $headers;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        Storage::fake('local');
        $this->enableFlag('wholesale_grn');
        [$this->sellerId, $this->sellerToken] = $this->seedSeller();
        [$this->otherSellerId, $this->otherSellerToken] = $this->seedSeller();
        $this->buyer = $this->seedBuyer();
        $this->orderId = $this->seedWholesaleOrder($this->buyer, null, 'out_for_delivery');
        $this->detailId = $this->seedLine($this->orderId);
        $this->seedDispatch($this->orderId);
        $this->headers = $this->actingAsCustomer($this->buyer);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function createGrn(array $items = [], array $overrides = [])
    {
        return $this->postJson("/api/v6/wholesale/orders/{$this->orderId}/grns", $this->grnPayload($items ?: [$this->line($this->detailId)], $overrides), $this->headers);
    }

    public function test_the_buyer_records_a_partial_receipt_with_a_computed_shortage(): void
    {
        $response = $this->createGrn()->assertCreated();

        $response->assertJsonPath('content.data.status', 'draft')
            ->assertJsonPath('content.data.items.0.shortage_qty', 2)
            ->assertJsonPath('content.data.items.0.accepted_qty', 35);
        $this->assertMatchesRegularExpression('/^GRN-\d{8}-[0-9A-F]{8}$/', $response->json('content.data.grn_number'));
    }

    public function test_several_partial_receipts_are_allowed_up_to_the_ordered_quantity(): void
    {
        $this->createGrn()->assertCreated();
        $this->createGrn([$this->line($this->detailId, ['dispatched_qty' => 60, 'received_qty' => 60, 'accepted_qty' => 57])])->assertCreated();

        $this->createGrn([$this->line($this->detailId, ['dispatched_qty' => 1, 'received_qty' => 1, 'accepted_qty' => 1, 'damaged_qty' => 0, 'rejected_qty' => 0])])
            ->assertStatus(422)->assertJsonPath('errors.0.error_code', 'quantity_exceeds_ordered');
        $this->assertSame(2, Grn::query()->where('order_id', $this->orderId)->count());
    }

    public function test_the_quantities_must_add_up(): void
    {
        $this->createGrn([$this->line($this->detailId, ['accepted_qty' => 30])])->assertStatus(422);
        $this->createGrn([$this->line($this->detailId, ['received_qty' => 41, 'accepted_qty' => 38])])->assertStatus(422);
        $this->createGrn([$this->line($this->detailId, ['dispatched_qty' => 0])])->assertStatus(422);
        $this->createGrn([], ['items' => []])->assertStatus(422);
        $this->assertSame(0, Grn::query()->count());
    }

    public function test_foreign_or_repeated_order_lines_are_refused(): void
    {
        $otherOrder = $this->seedWholesaleOrder($this->buyer);
        $foreign = $this->seedLine($otherOrder);

        $this->createGrn([$this->line($foreign)])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_line_not_found');
        $this->createGrn([$this->line($this->detailId, ['dispatched_qty' => 10, 'received_qty' => 10, 'accepted_qty' => 7]), $this->line($this->detailId, ['dispatched_qty' => 10, 'received_qty' => 10, 'accepted_qty' => 7])])
            ->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_line_repeated');
    }

    public function test_goods_cannot_be_received_before_dispatch_or_by_another_buyer(): void
    {
        DB::table('drojio_wholesale_fulfilments')->where('order_id', $this->orderId)->update(['status' => 'pending']);
        $this->createGrn()->assertStatus(422)->assertJsonPath('errors.0.error_code', 'order_not_dispatched');

        $this->actingAsCustomer($this->seedBuyer());
        $this->createGrn()->assertNotFound();
    }

    public function test_evidence_files_are_private_to_the_buyer_and_the_seller(): void
    {
        $response = $this->post("/api/v6/wholesale/orders/{$this->orderId}/grns", $this->grnPayload([$this->line($this->detailId)]) + ['attachments' => [UploadedFile::fake()->create('damage.pdf', 50, 'application/pdf')]], $this->headers + ['Accept' => 'application/json'])->assertCreated();

        $grnId = $response->json('content.data.id');
        $fileId = $response->json('content.data.attachments.0.id');
        $url = "/api/v6/wholesale/grns/{$grnId}/attachments/{$fileId}";

        $this->assertStringNotContainsString('wholesale\/grn', $response->getContent());
        $this->get($url, $this->headers + ['Accept' => 'application/json'])->assertOk();
        $this->get($url, $this->sellerAuth() + ['Accept' => 'application/json'])->assertOk();
        $this->get($url, $this->sellerAuth($this->otherSellerToken) + ['Accept' => 'application/json'])->assertNotFound();
        $this->get($url, ['Accept' => 'application/json'])->assertUnauthorized();
    }

    public function test_lists_and_details_are_visible_to_the_two_parties_only(): void
    {
        $grnId = $this->createGrn()->json('content.data.id');

        $this->getJson("/api/v6/wholesale/orders/{$this->orderId}/grns", $this->headers)->assertOk()->assertJsonCount(1, 'content.data');
        $this->getJson("/api/v6/wholesale/grns/{$grnId}", $this->sellerAuth())->assertOk();
        $this->getJson("/api/v6/wholesale/grns/{$grnId}", $this->sellerAuth($this->otherSellerToken))->assertNotFound();
        $this->getJson("/api/v6/wholesale/orders/{$this->orderId}/grns", $this->sellerAuth($this->otherSellerToken))->assertNotFound();

        $this->actingAsCustomer($this->seedBuyer());
        $this->getJson("/api/v6/wholesale/grns/{$grnId}", $this->headers)->assertNotFound();
        $this->getJson("/api/v6/wholesale/grns/{$grnId}")->assertUnauthorized();
    }

    public function test_a_receipt_is_submitted_once_and_then_can_be_disputed_once(): void
    {
        $grnId = $this->createGrn()->json('content.data.id');
        $reason = ['reason' => 'Two cartons arrived crushed and wet'];

        $this->postJson("/api/v6/wholesale/grns/{$grnId}/disputes", $reason, $this->headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'grn_wrong_state');
        $this->postJson("/api/v6/wholesale/grns/{$grnId}/submit", [], $this->headers)->assertOk()->assertJsonPath('content.data.status', 'submitted');
        $this->postJson("/api/v6/wholesale/grns/{$grnId}/submit", [], $this->headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'grn_wrong_state');

        $this->postJson("/api/v6/wholesale/grns/{$grnId}/disputes", ['reason' => 'bad'], $this->headers)->assertStatus(422);
        $this->postJson("/api/v6/wholesale/grns/{$grnId}/disputes", $reason, $this->headers)->assertCreated()->assertJsonPath('content.data.status', 'disputed');
        $this->postJson("/api/v6/wholesale/grns/{$grnId}/disputes", $reason, $this->headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'grn_dispute_already_open');
    }

    public function test_the_admin_verifies_and_resolves_disputes_with_an_audit_trail(): void
    {
        $grnId = $this->createGrn()->json('content.data.id');
        $service = app(GrnService::class);

        $this->assertFalse($service->verify($grnId, 1, [])['status']);
        $this->postJson("/api/v6/wholesale/grns/{$grnId}/submit", [], $this->headers)->assertOk();
        $this->assertTrue($service->verify($grnId, 1, ['note' => 'Counted'])['status']);

        $this->postJson("/api/v6/wholesale/grns/{$grnId}/disputes", ['reason' => 'Short by two units after recount'], $this->headers)->assertCreated();
        $result = $service->resolveDispute($grnId, 1, true, ['note' => 'Credit raised', 'adjustment_reference' => 'CN-991']);

        $this->assertTrue($result['status']);
        $this->assertSame('verified', $result['grn']->status);
        $this->assertSame('CN-991', $result['grn']->adjustment_reference);
        $this->assertSame('resolved', $result['grn']->disputes->first()->status);
        $this->assertFalse($service->resolveDispute($grnId, 1, false, ['note' => 'again'])['status']);
        $this->assertSame(2, DB::table('drojio_audit_logs')->where('action', 'like', 'wholesale_grn.%')->count());
    }
}
