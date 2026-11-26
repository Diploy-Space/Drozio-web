<?php

namespace Tests\Feature\QuickDelivery;

use App\Jobs\Quick\DeliverEscalationJob;
use App\Models\EscalationStep;
use App\Models\OrderEscalation;
use App\Models\QuickOrderMeta;
use App\Models\QuickStore;
use App\Services\New\Platform\FeatureFlagService;
use App\Services\New\QuickDelivery\Escalation\EscalationProcessorService;
use App\Services\New\QuickDelivery\Escalation\ProviderSettingsService;
use App\Services\New\QuickDelivery\QuickOrderMetaService;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Queue;
use Tests\TestCase;

class QuickEscalationFlowTest extends TestCase
{
    use DatabaseTransactions;

    private int $orderId;

    protected function setUp(): void
    {
        parent::setUp();

        config(['quick_delivery.default_calling_code' => '880']);
        app(FeatureFlagService::class)->updateStatus(
            app(FeatureFlagService::class)->findBy(['flag_key' => 'quick_escalation'])->id,
            true,
        );
    }

    private function seedOrder(int $ageSeconds = 120, string $paymentStatus = 'unpaid'): int
    {
        $sellerId = DB::table('sellers')->insertGetId([
            'f_name' => 'Test', 'l_name' => 'Vendor', 'phone' => '01712345678',
            'email' => 'vendor'.uniqid().'@example.test', 'password' => 'x', 'status' => 'approved',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $shopId = DB::table('shops')->insertGetId([
            'seller_id' => $sellerId, 'author_type' => 'vendor', 'name' => 'Test Shop',
            'address' => 'Dhaka', 'contact' => '01712345678', 'image' => 'def.png', 'banner' => 'def.png',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $store = QuickStore::query()->create(['shop_id' => $shopId, 'latitude' => 23.8, 'longitude' => 90.4, 'is_enabled' => true]);

        $this->orderId = random_int(9_000_000, 9_900_000);
        DB::table('orders')->insert([
            'id' => $this->orderId, 'customer_id' => '1', 'seller_id' => $sellerId, 'seller_is' => 'seller',
            'order_amount' => 150, 'payment_status' => $paymentStatus, 'order_status' => 'pending',
            'order_group_id' => 'quick-test-'.uniqid(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        app(QuickOrderMetaService::class)->create([
            'order_id' => $this->orderId, 'quick_store_id' => $store->id, 'estimated_minutes' => 25, 'target_minutes' => 30,
        ]);

        QuickOrderMeta::query()->where('order_id', $this->orderId)->update(['created_at' => now()->subSeconds($ageSeconds)]);

        return $this->orderId;
    }

    private function configureProviders(): void
    {
        $settings = app(ProviderSettingsService::class);
        $settings->save('whatsapp', ['status' => 1, 'phone_number_id' => '123', 'access_token' => 'wa-secret-token', 'template_name' => 'order_alert']);
        $settings->save('voice', ['status' => 1, 'account_sid' => 'ACtest', 'auth_token' => 'voice-secret', 'from_number' => '+14155550100']);
    }

    public function test_due_steps_are_queued_once_per_step_and_order(): void
    {
        Queue::fake();
        $orderId = $this->seedOrder(ageSeconds: 120);

        $queued = app(EscalationProcessorService::class)->queueDue();

        $this->assertSame(3, $queued);
        $this->assertEqualsCanonicalizing(['whatsapp', 'email', 'voice'], OrderEscalation::query()->where('order_id', $orderId)->pluck('channel')->all());
        Queue::assertPushed(DeliverEscalationJob::class, 3);

        $this->assertSame(0, app(EscalationProcessorService::class)->queueDue());
    }

    public function test_only_steps_past_their_delay_are_queued(): void
    {
        Queue::fake();
        $orderId = $this->seedOrder(ageSeconds: 70);

        app(EscalationProcessorService::class)->queueDue();

        $this->assertEqualsCanonicalizing(['whatsapp', 'email'], OrderEscalation::query()->where('order_id', $orderId)->pluck('channel')->all());
    }

    public function test_nothing_is_queued_while_the_feature_flag_is_off(): void
    {
        Queue::fake();
        app(FeatureFlagService::class)->updateStatus(app(FeatureFlagService::class)->findBy(['flag_key' => 'quick_escalation'])->id, false);
        $this->seedOrder();

        $this->assertSame(0, app(EscalationProcessorService::class)->queueDue());
    }

    public function test_whatsapp_and_voice_are_sent_logged_and_secrets_are_not_stored(): void
    {
        Queue::fake();
        Http::fake([
            'graph.facebook.com/*' => Http::response(['messages' => [['id' => 'wamid.123']], 'access_token' => 'leaked'], 200),
            'api.twilio.com/*' => Http::response(['sid' => 'CA123'], 201),
        ]);
        $this->configureProviders();
        $orderId = $this->seedOrder();

        $processor = app(EscalationProcessorService::class);
        $processor->queueDue();

        foreach (OrderEscalation::query()->where('order_id', $orderId)->whereIn('channel', ['whatsapp', 'voice'])->get() as $escalation) {
            $processor->deliver($escalation->id);
        }

        $whatsapp = OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'whatsapp')->first();
        $voice = OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'voice')->first();

        $this->assertSame('sent', $whatsapp->status);
        $this->assertSame('wamid.123', $whatsapp->provider_reference);
        $this->assertSame('sent', $voice->status);
        $this->assertSame('CA123', $voice->provider_reference);
        $this->assertStringNotContainsString('leaked', json_encode($whatsapp->provider_response));
        $this->assertStringNotContainsString('wa-secret-token', json_encode($whatsapp->provider_response));
        Http::assertSent(fn ($request) => str_contains($request->url(), 'graph.facebook.com') && $request->hasHeader('Authorization', 'Bearer wa-secret-token'));
    }

    public function test_a_provider_failure_is_recorded_and_retried_per_policy(): void
    {
        Queue::fake();
        Http::fake(['graph.facebook.com/*' => Http::response(['error' => 'bad'], 500)]);
        $this->configureProviders();
        $orderId = $this->seedOrder();

        $processor = app(EscalationProcessorService::class);
        $processor->queueDue();
        $first = OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'whatsapp')->first();
        $processor->deliver($first->id);

        $first->refresh();
        $this->assertSame('failed', $first->status);
        $this->assertSame('provider_http_500', $first->error_message);

        $this->assertSame(0, $processor->queueDue());

        OrderEscalation::query()->whereKey($first->id)->update(['updated_at' => now()->subSeconds(60)]);
        $processor->queueDue();

        $this->assertSame(2, OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'whatsapp')->count());
    }

    public function test_an_unconfigured_provider_fails_without_calling_out(): void
    {
        Queue::fake();
        Http::fake();
        $orderId = $this->seedOrder();

        $processor = app(EscalationProcessorService::class);
        $processor->queueDue();
        $whatsapp = OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'whatsapp')->first();
        $processor->deliver($whatsapp->id);

        $this->assertSame('provider_not_configured', $whatsapp->refresh()->error_message);
        Http::assertNothingSent();
    }

    public function test_email_is_sent_to_the_vendor(): void
    {
        Queue::fake();
        Mail::fake();
        $orderId = $this->seedOrder();

        $processor = app(EscalationProcessorService::class);
        $processor->queueDue();
        $email = OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'email')->first();
        $processor->deliver($email->id);

        $this->assertSame('sent', $email->refresh()->status);
    }

    public function test_escalation_is_skipped_once_the_vendor_has_answered(): void
    {
        Queue::fake();
        Http::fake();
        $orderId = $this->seedOrder();

        $processor = app(EscalationProcessorService::class);
        $processor->queueDue();
        app(QuickOrderMetaService::class)->transition($orderId, 'accepted', 'vendor', 1);
        $whatsapp = OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'whatsapp')->first();
        $processor->deliver($whatsapp->id);

        $this->assertSame('skipped', $whatsapp->refresh()->status);
        $this->assertSame('order_no_longer_pending', $whatsapp->error_message);
        Http::assertNothingSent();
    }

    public function test_auto_cancel_cancels_the_order_and_flags_a_paid_order_for_refund(): void
    {
        Queue::fake();
        EscalationStep::query()->where('channel', 'auto_cancel')->update(['is_active' => true, 'delay_seconds' => 100]);
        $orderId = $this->seedOrder(ageSeconds: 150, paymentStatus: 'paid');

        $processor = app(EscalationProcessorService::class);
        $processor->queueDue();
        $cancel = OrderEscalation::query()->where('order_id', $orderId)->where('channel', 'auto_cancel')->first();
        $processor->deliver($cancel->id);

        $meta = QuickOrderMeta::query()->where('order_id', $orderId)->first();
        $this->assertSame('cancelled', $meta->status);
        $this->assertSame('system', $meta->cancelled_by);
        $this->assertTrue($meta->refund_required);
        $this->assertSame('sent', $cancel->refresh()->status);
        $this->assertContains('order_cancelled', app(QuickOrderMetaService::class)->getTimeline($orderId)->pluck('event_type')->all());
    }
}
