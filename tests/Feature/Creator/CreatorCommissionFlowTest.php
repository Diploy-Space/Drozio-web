<?php

namespace Tests\Feature\Creator;

use App\Models\CreatorCommission;
use App\Models\CreatorLedgerEntry;
use App\Models\CreatorProfile;
use App\Models\Reel;
use App\Models\User;
use App\Services\New\Creator\CommissionService;
use App\Services\New\Creator\CreatorLedgerService;
use App\Services\New\Creator\CreatorSettingsService;
use App\Services\New\Creator\PayoutService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use LogicException;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Creator\Concerns\SeedsCreators;
use Tests\TestCase;

class CreatorCommissionFlowTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsCreators;

    private CreatorProfile $creator;

    private Reel $reel;

    private User $buyer;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->enableCreatorFlag();
        $this->seedSellerAndProduct();
        app(CreatorSettingsService::class)->save(['hold_days' => 60, 'attribution_window_days' => 7, 'max_affiliate_rate' => 20, 'min_payout_amount' => 50, 'auto_approve_reels' => false]);
        $this->creator = $this->seedCreator();
        $this->reel = $this->approvedReel($this->creator, [$this->productId]);
        $this->buyer = $this->seedUser('buyer');
        $this->enableAffiliate(10);
    }

    protected function tearDown(): void
    {
        $this->travelBack();
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function enableAffiliate(float $rate, ?int $productId = null): void
    {
        DB::table('drojio_affiliate_settings')->updateOrInsert(['product_id' => $productId ?? $this->productId], ['seller_id' => $this->sellerId, 'is_enabled' => 1, 'rate_percent' => $rate, 'created_at' => now(), 'updated_at' => now()]);
    }

    private function click(User $user, ?Reel $reel = null, ?int $productId = null): void
    {
        $reel ??= $this->reel;
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'product_click', 'product_id' => $productId ?? $this->productId], $this->bearerLike($user))->assertOk();
    }

    private function deliveredOrder(User $customer, int $qty = 2, float $price = 100, float $lineDiscount = 20, string $status = 'delivered', ?int $productId = null, $createdAt = null): array
    {
        $orderId = random_int(8_000_000, 8_900_000);
        $createdAt ??= now()->addMinute();
        DB::table('orders')->insert([
            'id' => $orderId, 'customer_id' => (string) $customer->id, 'is_guest' => 0, 'seller_id' => $this->sellerId, 'seller_is' => 'seller',
            'order_amount' => $price * $qty, 'payment_status' => 'paid', 'order_status' => $status, 'order_group_id' => 'cr-'.uniqid(),
            'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        $detailId = DB::table('order_details')->insertGetId([
            'order_id' => $orderId, 'product_id' => $productId ?? $this->productId, 'seller_id' => $this->sellerId, 'qty' => $qty, 'price' => $price,
            'discount' => $lineDiscount, 'tax' => 0, 'created_at' => $createdAt, 'updated_at' => $createdAt,
        ]);
        DB::table('order_status_histories')->insert(['order_id' => $orderId, 'user_id' => 1, 'user_type' => 'admin', 'status' => 'delivered', 'created_at' => now()->addMinutes(2), 'updated_at' => now()->addMinutes(2)]);

        return [$orderId, $detailId];
    }

    private function accrue(): int
    {
        return app(CommissionService::class)->accrueDelivered();
    }

    private function balance(): array
    {
        return app(CreatorLedgerService::class)->getBalance($this->creator->id);
    }

    public function test_a_product_click_by_another_customer_creates_an_attribution_with_the_vendors_rate(): void
    {
        $this->click($this->buyer);

        $attribution = DB::table('drojio_creator_attributions')->first();
        $this->assertSame($this->creator->id, (int) $attribution->creator_id);
        $this->assertEquals(10.0, (float) $attribution->rate_percent);
        $this->assertTrue(Carbon::parse($attribution->expires_at)->isFuture());
    }

    public function test_no_attribution_is_made_for_the_creator_themselves_for_disabled_products_or_guests(): void
    {
        $this->click($this->creator->user);
        DB::table('drojio_affiliate_settings')->update(['is_enabled' => 0]);
        $this->click($this->buyer);
        $this->postJson("/api/v6/creator/reels/{$this->reel->id}/events", ['type' => 'product_click', 'product_id' => $this->productId])->assertOk();

        $this->assertSame(0, DB::table('drojio_creator_attributions')->count());
    }

    public function test_an_active_campaign_adds_a_bonus_that_is_capped_at_the_platform_limit(): void
    {
        DB::table('drojio_creator_campaigns')->insert(['name' => 'Sale', 'bonus_rate_percent' => 5, 'starts_at' => now()->subDay(), 'ends_at' => now()->addDay(), 'is_active' => 1, 'created_at' => now(), 'updated_at' => now()]);
        $this->click($this->buyer);
        $this->assertEquals(15.0, (float) DB::table('drojio_creator_attributions')->latest('id')->value('rate_percent'));

        $this->enableAffiliate(18);
        $this->click($this->buyer);
        $this->assertEquals(20.0, (float) DB::table('drojio_creator_attributions')->latest('id')->value('rate_percent'));
    }

    public function test_a_delivered_attributed_order_accrues_a_pending_commission_held_for_sixty_days(): void
    {
        $this->click($this->buyer);
        [$orderId] = $this->deliveredOrder($this->buyer);

        $this->assertSame(1, $this->accrue());

        $commission = CreatorCommission::query()->where('order_id', $orderId)->firstOrFail();
        $this->assertEquals(180.0, (float) $commission->base_amount);
        $this->assertEquals(18.0, (float) $commission->amount);
        $this->assertSame('accrued', $commission->status);
        $this->assertSame(60, (int) $commission->delivered_at->diffInDays($commission->available_at));
        $this->assertSame(['available' => '0.00', 'pending' => '18.00'], array_intersect_key($this->balance(), ['available' => 1, 'pending' => 1]));
    }

    public function test_accrual_runs_once_per_order_line(): void
    {
        $this->click($this->buyer);
        $this->deliveredOrder($this->buyer);

        $this->assertSame(1, $this->accrue());
        $this->assertSame(0, $this->accrue());
        $this->assertSame(1, DB::table('drojio_creator_ledger')->where('entry_type', 'commission_accrual')->count());
    }

    public function test_the_commission_becomes_available_only_after_the_hold(): void
    {
        $this->click($this->buyer);
        $this->deliveredOrder($this->buyer);
        $this->accrue();

        $this->travelTo(now()->addDays(30));
        $this->assertSame('0.00', $this->balance()['available']);

        $this->travelTo(now()->addDays(40));
        $this->assertSame('18.00', $this->balance()['available']);
        $this->assertSame('0.00', $this->balance()['pending']);
    }

    public function test_the_hold_period_is_configurable(): void
    {
        app(CreatorSettingsService::class)->save(['hold_days' => 7]);
        $this->click($this->buyer);
        $this->deliveredOrder($this->buyer);
        $this->accrue();

        $commission = CreatorCommission::query()->firstOrFail();
        $this->assertSame(7, (int) $commission->delivered_at->diffInDays($commission->available_at));
    }

    public function test_orders_before_the_click_after_expiry_or_not_delivered_earn_nothing(): void
    {
        $this->deliveredOrder($this->buyer, createdAt: now()->subHour());
        $this->click($this->buyer);
        $this->deliveredOrder($this->buyer, status: 'pending');
        $this->deliveredOrder($this->buyer, createdAt: now()->addDays(8));

        $this->assertSame(0, $this->accrue());
        $this->assertSame(0, DB::table('drojio_creator_commissions')->count());
    }

    public function test_a_purchase_of_an_untagged_other_product_earns_nothing(): void
    {
        $this->click($this->buyer);
        $this->deliveredOrder($this->buyer, productId: $this->seedProduct($this->sellerId));

        $this->assertSame(0, $this->accrue());
    }

    public function test_the_creators_own_purchase_is_voided_not_paid(): void
    {
        $this->enableAffiliate(10);
        DB::table('drojio_creator_attributions')->insert(['user_id' => $this->creator->user_id, 'creator_id' => $this->creator->id, 'reel_id' => $this->reel->id, 'product_id' => $this->productId, 'rate_percent' => 10, 'clicked_at' => now()->subMinute(), 'expires_at' => now()->addDays(7), 'created_at' => now()]);
        $this->deliveredOrder($this->creator->user);

        $this->assertSame(0, $this->accrue());
        $commission = CreatorCommission::query()->firstOrFail();
        $this->assertSame('void', $commission->status);
        $this->assertSame('self_purchase', $commission->void_reason);
        $this->assertSame(0, DB::table('drojio_creator_ledger')->count());
    }

    public function test_the_most_recent_click_wins_between_two_creators(): void
    {
        $other = $this->seedCreator();
        $otherReel = $this->approvedReel($other, [$this->productId]);
        $this->click($this->buyer);
        $this->click($this->buyer, $otherReel);
        $this->deliveredOrder($this->buyer);

        $this->accrue();

        $this->assertSame($other->id, (int) CreatorCommission::query()->firstOrFail()->creator_id);
        $this->assertSame(0, DB::table('drojio_creator_ledger')->where('creator_id', $this->creator->id)->count());
    }

    public function test_the_applied_rate_never_exceeds_the_platform_limit_even_if_it_is_lowered_later(): void
    {
        $this->enableAffiliate(18);
        $this->click($this->buyer);
        app(CreatorSettingsService::class)->save(['max_affiliate_rate' => 12]);
        $this->deliveredOrder($this->buyer);

        $this->accrue();

        $this->assertEquals(12.0, (float) CreatorCommission::query()->firstOrFail()->rate_percent);
        $this->assertEquals(21.6, (float) CreatorCommission::query()->firstOrFail()->amount);
    }

    public function test_a_cancelled_order_reverses_the_commission_with_a_compensating_entry(): void
    {
        $this->click($this->buyer);
        [$orderId] = $this->deliveredOrder($this->buyer);
        $this->accrue();

        DB::table('orders')->where('id', $orderId)->update(['order_status' => 'returned']);
        $this->assertSame(1, app(CommissionService::class)->reverseCancelledOrRefunded());
        $this->assertSame(0, app(CommissionService::class)->reverseCancelledOrRefunded());

        $this->assertSame('reversed', CreatorCommission::query()->firstOrFail()->status);
        $this->assertSame(['commission_accrual' => 18.0, 'commission_reversal' => -18.0], DB::table('drojio_creator_ledger')->pluck('amount', 'entry_type')->map(fn ($amount) => (float) $amount)->all());
        $this->assertSame('0.00', $this->balance()['pending']);
    }

    public function test_an_approved_refund_reverses_the_commission(): void
    {
        $this->click($this->buyer);
        [$orderId, $detailId] = $this->deliveredOrder($this->buyer);
        $this->accrue();
        DB::table('refund_requests')->insert(['order_details_id' => $detailId, 'customer_id' => $this->buyer->id, 'status' => 'approved', 'amount' => 180, 'product_id' => $this->productId, 'order_id' => $orderId, 'created_at' => now(), 'updated_at' => now()]);

        $this->assertSame(1, app(CommissionService::class)->reverseCancelledOrRefunded());
        $this->assertSame('refunded', CreatorCommission::query()->firstOrFail()->reversal_reason);
    }

    public function test_the_ledger_is_append_only(): void
    {
        $entry = app(CreatorLedgerService::class)->append($this->creator->id, CreatorLedgerEntry::TYPE_ADJUSTMENT, 5, now());

        try {
            $entry->update(['amount' => 500]);
            $this->fail('The ledger accepted an update.');
        } catch (LogicException) {
            $this->assertTrue(true);
        }

        $this->expectException(LogicException::class);
        $entry->delete();
    }

    private function fundBalance(float $amount): void
    {
        app(CreatorLedgerService::class)->append($this->creator->id, CreatorLedgerEntry::TYPE_ADJUSTMENT, $amount, now()->subMinute(), null, null, 'test funding');
    }

    public function test_a_payout_request_holds_the_funds_and_respects_minimum_and_balance(): void
    {
        $this->fundBalance(300);
        $headers = $this->actingAsCustomer($this->creator->user) + ['Idempotency-Key' => 'pay-'.uniqid().'-key'];

        $this->postJson('/api/v6/creator/payout-requests', ['amount' => 20, 'method' => 'wallet'], $headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'below_minimum_payout');
        $this->postJson('/api/v6/creator/payout-requests', ['amount' => 500, 'method' => 'wallet'], ['Idempotency-Key' => 'pay-b-'.uniqid()] + $headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'insufficient_available_balance');

        $created = $this->postJson('/api/v6/creator/payout-requests', ['amount' => 200, 'method' => 'wallet'], ['Idempotency-Key' => 'pay-c-'.uniqid()] + $headers)->assertOk();
        $this->assertSame('requested', $created->json('content.data.status'));
        $this->assertSame('100.00', $this->balance()['available']);
        $this->assertSame('200.00', $this->balance()['payout_in_progress']);

        $this->postJson('/api/v6/creator/payout-requests', ['amount' => 150, 'method' => 'wallet'], ['Idempotency-Key' => 'pay-d-'.uniqid()] + $headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'insufficient_available_balance');
    }

    public function test_a_payout_request_needs_an_idempotency_key_and_bank_details_for_transfers(): void
    {
        $this->fundBalance(300);
        $headers = $this->actingAsCustomer($this->creator->user);

        $this->postJson('/api/v6/creator/payout-requests', ['amount' => 100, 'method' => 'wallet'], $headers)->assertStatus(422);
        $this->postJson('/api/v6/creator/payout-requests', ['amount' => 100, 'method' => 'bank_transfer'], $headers + ['Idempotency-Key' => 'pay-e-'.uniqid()])->assertStatus(422);
    }

    public function test_the_same_idempotency_key_never_creates_two_payouts(): void
    {
        $this->fundBalance(300);
        $headers = $this->actingAsCustomer($this->creator->user) + ['Idempotency-Key' => 'pay-same-key-1'];

        $this->postJson('/api/v6/creator/payout-requests', ['amount' => 100, 'method' => 'wallet'], $headers)->assertOk();
        $this->postJson('/api/v6/creator/payout-requests', ['amount' => 100, 'method' => 'wallet'], $headers)->assertOk()->assertHeader('Idempotent-Replayed', 'true');

        $this->assertSame(1, DB::table('drojio_creator_payouts')->count());
        $this->assertSame('200.00', $this->balance()['available']);
    }

    public function test_approving_a_wallet_payout_credits_the_customer_wallet_once(): void
    {
        $this->fundBalance(300);
        $payout = app(PayoutService::class)->request($this->creator, 120, 'wallet', [])['payout'];

        $approved = app(PayoutService::class)->approve($payout->id, 1);
        $again = app(PayoutService::class)->approve($payout->id, 1);

        $this->assertTrue($approved['status']);
        $this->assertSame('paid', $approved['payout']->status);
        $this->assertStringStartsWith('wallet:', $approved['payout']->reference);
        $this->assertFalse($again['status']);
        $this->assertEquals(120.0, (float) DB::table('users')->where('id', $this->creator->user_id)->value('wallet_balance'));
        $this->assertSame('120.00', $this->balance()['paid_out']);
    }

    public function test_rejecting_a_payout_returns_the_funds_with_a_compensating_entry(): void
    {
        $this->fundBalance(300);
        $payout = app(PayoutService::class)->request($this->creator, 120, 'wallet', [])['payout'];
        $this->assertSame('180.00', $this->balance()['available']);

        $rejected = app(PayoutService::class)->reject($payout->id, 'Details unclear', 1);

        $this->assertTrue($rejected['status']);
        $this->assertSame('300.00', $this->balance()['available']);
        $this->assertSame(['adjustment', 'payout_request', 'payout_reversal'], DB::table('drojio_creator_ledger')->orderBy('id')->pluck('entry_type')->all());
        $this->assertFalse(app(PayoutService::class)->reject($payout->id, 'Again', 1)['status']);
    }

    public function test_bank_payouts_are_approved_then_marked_paid_and_the_account_is_masked_and_encrypted(): void
    {
        $this->fundBalance(300);
        $headers = $this->actingAsCustomer($this->creator->user) + ['Idempotency-Key' => 'pay-bank-'.uniqid()];
        $response = $this->postJson('/api/v6/creator/payout-requests', ['amount' => 100, 'method' => 'bank_transfer', 'details' => ['account_name' => 'A Creator', 'bank_name' => 'City Bank', 'account_number' => '1234567890']], $headers)->assertOk();

        $this->assertSame('****7890', $response->json('content.data.account'));
        $this->assertStringNotContainsString('1234567890', DB::table('drojio_creator_payouts')->value('details'));

        $payoutId = $response->json('content.data.id');
        $this->assertSame('approved', app(PayoutService::class)->approve($payoutId, 1)['payout']->status);
        $this->assertSame(0.0, (float) DB::table('users')->where('id', $this->creator->user_id)->value('wallet_balance'));
        $this->assertTrue(app(PayoutService::class)->markPaid($payoutId, 'TXN-445566', 1)['status']);
        $this->assertSame('paid', DB::table('drojio_creator_payouts')->where('id', $payoutId)->value('status'));
        $this->assertFalse(app(PayoutService::class)->markPaid($payoutId, 'TXN-again', 1)['status']);
    }

    public function test_commissions_and_payouts_lists_belong_to_the_creator_only(): void
    {
        $this->click($this->buyer);
        $this->deliveredOrder($this->buyer);
        $this->accrue();

        $mine = $this->getJson('/api/v6/creator/commissions', $this->actingAsCustomer($this->creator->user))->assertOk();
        $this->assertCount(1, $mine->json('content.data'));
        $this->assertEquals(18.0, $mine->json('content.data.0.amount'));
        $this->assertFalse($mine->json('content.data.0.is_available'));

        $other = $this->seedCreator();
        $this->getJson('/api/v6/creator/commissions', $this->actingAsCustomer($other->user))->assertOk()->assertJsonCount(0, 'content.data');
    }

    public function test_the_affiliate_setting_is_visible_to_creators_with_the_effective_rate(): void
    {
        $this->getJson("/api/v6/creator/products/{$this->productId}/affiliate-settings", $this->actingAsCustomer($this->creator->user))
            ->assertOk()->assertJsonPath('content.data.is_enabled', true)->assertJsonPath('content.data.rate_percent', 10);
    }

    public function test_a_vendor_sets_the_rate_within_the_platform_limit_for_their_own_products_only(): void
    {
        $headers = ['Authorization' => 'Bearer '.$this->sellerToken];

        $this->putJson("/api/v6/drojio/vendor/products/{$this->productId}/affiliate-settings", ['is_enabled' => true, 'rate_percent' => 12.5], $headers)->assertOk()->assertJsonPath('content.data.rate_percent', 12.5);
        $this->putJson("/api/v6/drojio/vendor/products/{$this->productId}/affiliate-settings", ['is_enabled' => true, 'rate_percent' => 35], $headers)
            ->assertStatus(422)->assertJsonPath('errors.0.error_code', 'rate_above_platform_limit')->assertJsonPath('content.max_rate_percent', 20);

        $otherSeller = DB::table('sellers')->insertGetId(['f_name' => 'O', 'l_name' => 'S', 'phone' => '018'.random_int(10000000, 99999999), 'email' => 'o'.uniqid().'@example.test', 'password' => 'x', 'status' => 'approved', 'auth_token' => str_repeat('o', 40).uniqid(), 'created_at' => now(), 'updated_at' => now()]);
        $otherToken = DB::table('sellers')->where('id', $otherSeller)->value('auth_token');
        $this->putJson("/api/v6/drojio/vendor/products/{$this->productId}/affiliate-settings", ['is_enabled' => true, 'rate_percent' => 5], ['Authorization' => 'Bearer '.$otherToken])->assertNotFound();

        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'affiliate_setting.saved')->count());
    }
}
