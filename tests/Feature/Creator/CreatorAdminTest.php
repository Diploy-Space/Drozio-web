<?php

namespace Tests\Feature\Creator;

use App\Models\Admin;
use App\Models\CreatorLedgerEntry;
use App\Models\CreatorProfile;
use App\Models\Reel;
use App\Services\New\Creator\CreatorLedgerService;
use App\Services\New\Creator\CreatorSettingsService;
use App\Services\New\Creator\PayoutService;
use App\Services\New\Creator\ReelService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Creator\Concerns\SeedsCreators;
use Tests\TestCase;

class CreatorAdminTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsCreators;

    private Admin $admin;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->enableCreatorFlag();
        $this->seedSellerAndProduct();
        app(CreatorSettingsService::class)->save(['min_payout_amount' => 50, 'auto_approve_reels' => false]);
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

    public function test_an_admin_approves_a_pending_creator_who_can_then_upload(): void
    {
        $creator = $this->seedCreator(null, CreatorProfile::STATUS_PENDING);

        $this->asAdmin()->post(route('admin.settings.creator.creators.review', $creator->id), ['action' => 'approve'])->assertRedirect();

        $this->assertSame('approved', $creator->fresh()->status);
        $this->assertNotNull($creator->fresh()->approved_at);
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'creator.approve')->count());
    }

    public function test_rejecting_or_suspending_needs_a_reason(): void
    {
        $creator = $this->seedCreator(null, CreatorProfile::STATUS_PENDING);

        $this->asAdmin()->post(route('admin.settings.creator.creators.review', $creator->id), ['action' => 'reject'])->assertSessionHasErrors('reason');
        $this->asAdmin()->post(route('admin.settings.creator.creators.review', $creator->id), ['action' => 'suspend'])->assertSessionHasErrors('reason');
        $this->asAdmin()->post(route('admin.settings.creator.creators.review', $creator->id), ['action' => 'delete'])->assertSessionHasErrors('action');

        $this->asAdmin()->post(route('admin.settings.creator.creators.review', $creator->id), ['action' => 'reject', 'reason' => 'Incomplete profile'])->assertRedirect();
        $this->assertSame('rejected', $creator->fresh()->status);
        $this->assertSame('Incomplete profile', $creator->fresh()->rejection_reason);
    }

    public function test_a_suspended_creators_reels_leave_the_feed_and_their_tools_stop(): void
    {
        $creator = $this->seedCreator();
        $this->approvedReel($creator);

        $this->asAdmin()->post(route('admin.settings.creator.creators.review', $creator->id), ['action' => 'suspend', 'reason' => 'Policy breach'])->assertRedirect();

        $this->getJson('/api/v6/creator/reels/feed')->assertOk()->assertJsonCount(0, 'content.data');
        $this->getJson('/api/v6/creator/reels', $this->actingAsCustomer($creator->user))->assertForbidden();
    }

    public function test_the_admin_approves_a_pending_reel_and_it_goes_public(): void
    {
        $creator = $this->seedCreator();
        $reel = app(ReelService::class)->create($creator, $this->mp4(), null, ['duration_seconds' => 15])['reel'];

        $this->asAdmin()->post(route('admin.settings.creator.reels.approve', $reel->id))->assertRedirect();

        $reel->refresh();
        $this->assertSame(Reel::STATUS_APPROVED, $reel->status);
        $this->assertTrue(Storage::disk('public')->exists($reel->public_video_path));
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'creator_reel.approved')->count());
    }

    public function test_rejecting_and_removing_a_reel_needs_a_reason(): void
    {
        $creator = $this->seedCreator();
        $pending = app(ReelService::class)->create($creator, $this->mp4(), null, ['duration_seconds' => 15])['reel'];
        $live = $this->approvedReel($creator);

        $this->asAdmin()->post(route('admin.settings.creator.reels.reject', $pending->id), [])->assertSessionHasErrors('reason');
        $this->asAdmin()->post(route('admin.settings.creator.reels.reject', $pending->id), ['reason' => 'Off topic'])->assertRedirect();
        $this->assertSame('rejected', $pending->fresh()->status);

        $publicPath = $live->public_video_path;
        $this->asAdmin()->post(route('admin.settings.creator.reels.remove', $live->id), ['reason' => 'Reported by users'])->assertRedirect();
        $this->assertSame('removed', $live->fresh()->status);
        $this->assertFalse(Storage::disk('public')->exists($publicPath));
    }

    public function test_the_private_video_is_streamed_to_admins_only(): void
    {
        $reel = app(ReelService::class)->create($this->seedCreator(), $this->mp4(), null, ['duration_seconds' => 15])['reel'];

        $response = $this->asAdmin()->get(route('admin.settings.creator.reels.preview', [$reel->id, 'video']))->assertOk();
        $this->assertSame('video/mp4', $response->headers->get('Content-Type'));
        $this->assertStringContainsString('no-store', $response->headers->get('Cache-Control'));

        $this->asAdmin()->get(route('admin.settings.creator.reels.preview', [$reel->id, 'thumbnail']))->assertNotFound();
        $this->asAdmin()->get(route('admin.settings.creator.reels.preview', [$reel->id, 'secrets']))->assertNotFound();

        auth('admin')->logout();
        $this->get(route('admin.settings.creator.reels.preview', [$reel->id, 'video']))->assertRedirect();
    }

    public function test_approving_a_wallet_payout_from_the_admin_credits_the_wallet_and_is_audited(): void
    {
        $creator = $this->seedCreator();
        app(CreatorLedgerService::class)->append($creator->id, CreatorLedgerEntry::TYPE_ADJUSTMENT, 400, now()->subMinute());
        $payout = app(PayoutService::class)->request($creator, 150, 'wallet', [])['payout'];

        $this->asAdmin()->post(route('admin.settings.creator.payouts.approve', $payout->id))->assertRedirect();

        $this->assertSame('paid', $payout->fresh()->status);
        $this->assertEquals(150.0, (float) DB::table('users')->where('id', $creator->user_id)->value('wallet_balance'));
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'creator_payout.approved')->count());

        $this->asAdmin()->post(route('admin.settings.creator.payouts.approve', $payout->id))->assertRedirect();
        $this->assertEquals(150.0, (float) DB::table('users')->where('id', $creator->user_id)->value('wallet_balance'));
    }

    public function test_rejecting_a_payout_needs_a_reason_and_returns_the_funds(): void
    {
        $creator = $this->seedCreator();
        app(CreatorLedgerService::class)->append($creator->id, CreatorLedgerEntry::TYPE_ADJUSTMENT, 400, now()->subMinute());
        $payout = app(PayoutService::class)->request($creator, 150, 'wallet', [])['payout'];

        $this->asAdmin()->post(route('admin.settings.creator.payouts.reject', $payout->id), [])->assertSessionHasErrors('reason');
        $this->asAdmin()->post(route('admin.settings.creator.payouts.reject', $payout->id), ['reason' => 'Account mismatch'])->assertRedirect();

        $this->assertSame('rejected', $payout->fresh()->status);
        $this->assertSame('400.00', app(CreatorLedgerService::class)->getBalance($creator->id)['available']);
    }

    public function test_a_bank_payout_is_paid_with_a_reference_only_after_approval(): void
    {
        $creator = $this->seedCreator();
        app(CreatorLedgerService::class)->append($creator->id, CreatorLedgerEntry::TYPE_ADJUSTMENT, 400, now()->subMinute());
        $payout = app(PayoutService::class)->request($creator, 150, 'bank_transfer', ['account_name' => 'A B', 'bank_name' => 'City', 'account_number' => '99887766'])['payout'];

        $this->asAdmin()->post(route('admin.settings.creator.payouts.paid', $payout->id), ['reference' => 'TXN-1001'])->assertRedirect();
        $this->assertSame('requested', $payout->fresh()->status);

        $this->asAdmin()->post(route('admin.settings.creator.payouts.approve', $payout->id))->assertRedirect();
        $this->asAdmin()->post(route('admin.settings.creator.payouts.paid', $payout->id), [])->assertSessionHasErrors('reference');
        $this->asAdmin()->post(route('admin.settings.creator.payouts.paid', $payout->id), ['reference' => 'TXN-1001'])->assertRedirect();

        $this->assertSame('paid', $payout->fresh()->status);
        $this->assertSame('TXN-1001', $payout->fresh()->reference);
    }

    public function test_settings_are_validated_saved_and_drive_new_behaviour(): void
    {
        $payload = ['hold_days' => 45, 'attribution_window_days' => 10, 'max_affiliate_rate' => 15, 'min_payout_amount' => 250, 'max_reel_mb' => 80, 'max_reel_seconds' => 120, 'max_tags_per_reel' => 4, 'auto_approve_reels' => 1];

        $this->asAdmin()->post(route('admin.settings.creator.settings.save'), $payload)->assertRedirect();

        $settings = app(CreatorSettingsService::class)->get();
        $this->assertSame(45, (int) $settings['hold_days']);
        $this->assertTrue($settings['auto_approve_reels']);
        $this->assertFalse($settings['auto_approve_creators']);

        $this->asAdmin()->post(route('admin.settings.creator.settings.save'), array_merge($payload, ['hold_days' => 999, 'max_affiliate_rate' => 500]))->assertSessionHasErrors(['hold_days', 'max_affiliate_rate']);

        $creator = $this->seedCreator();
        $result = app(ReelService::class)->create($creator, $this->mp4(), null, ['duration_seconds' => 10]);
        $this->assertSame('approved', $result['reel']->status);
    }

    public function test_campaigns_can_be_created_edited_and_deleted_with_valid_dates(): void
    {
        $payload = ['name' => 'Festival', 'bonus_rate_percent' => 4, 'starts_at' => now()->addDay()->format('Y-m-d H:i'), 'ends_at' => now()->addDays(5)->format('Y-m-d H:i'), 'is_active' => 1];

        $this->asAdmin()->post(route('admin.settings.creator.settings.campaigns.save'), array_merge($payload, ['ends_at' => now()->subDay()->format('Y-m-d H:i')]))->assertSessionHasErrors('ends_at');
        $this->asAdmin()->post(route('admin.settings.creator.settings.campaigns.save'), $payload)->assertRedirect();

        $id = DB::table('drojio_creator_campaigns')->value('id');
        $this->asAdmin()->post(route('admin.settings.creator.settings.campaigns.save', $id), array_merge($payload, ['name' => 'Festival Plus']))->assertRedirect();
        $this->assertSame('Festival Plus', DB::table('drojio_creator_campaigns')->where('id', $id)->value('name'));

        $this->asAdmin()->delete(route('admin.settings.creator.settings.campaigns.delete', $id))->assertRedirect();
        $this->assertSame(0, DB::table('drojio_creator_campaigns')->count());
        $this->assertGreaterThanOrEqual(3, DB::table('drojio_audit_logs')->where('action', 'like', 'creator_campaign.%')->count());
    }
}
