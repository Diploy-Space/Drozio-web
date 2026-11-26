<?php

namespace Tests\Feature\Creator;

use App\Models\CreatorProfile;
use App\Models\Reel;
use App\Services\New\Creator\CreatorSettingsService;
use App\Services\New\Creator\ReelService;
use App\Services\New\Platform\FeatureFlagService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Storage;
use Illuminate\Testing\TestResponse;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Creator\Concerns\SeedsCreators;
use Tests\TestCase;

class CreatorApiFlowTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsCreators;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->enableCreatorFlag();
        $this->seedSellerAndProduct();
        app(CreatorSettingsService::class)->save(['auto_approve_creators' => false, 'auto_approve_reels' => false, 'max_tags_per_reel' => 2]);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function upload(array $headers, array $extra = []): TestResponse
    {
        return $this->post('/api/v6/creator/reels', $extra + ['video' => $this->mp4(), 'duration_seconds' => 30, 'caption' => 'Look at this'], $headers + ['Idempotency-Key' => 'reel-'.uniqid().'-key', 'Accept' => 'application/json']);
    }

    public function test_the_whole_family_is_behind_the_feature_flag(): void
    {
        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'creator_commerce'])->id, false);

        $this->getJson('/api/v6/creator/reels/feed')->assertForbidden()->assertJsonPath('errors.0.error_code', 'feature_disabled');
    }

    public function test_applying_creates_a_pending_profile_and_the_handle_is_normalised(): void
    {
        $user = $this->seedUser();
        $headers = $this->actingAsCustomer($user);

        $this->postJson('/api/v6/creator/profile', ['handle' => '  Fancy_Finds ', 'display_name' => 'Fancy Finds', 'bio' => 'Deals'], $headers)
            ->assertOk()->assertJsonPath('content.data.handle', 'fancy_finds')->assertJsonPath('content.data.status', 'pending');

        $this->postJson('/api/v6/creator/profile', ['handle' => 'another', 'display_name' => 'Again'], $headers)->assertStatus(409);
    }

    public function test_handles_must_be_unique_and_well_formed(): void
    {
        $this->seedCreator()->update(['handle' => 'taken_handle']);
        $headers = $this->actingAsCustomer($this->seedUser());

        $this->postJson('/api/v6/creator/profile', ['handle' => 'taken_handle', 'display_name' => 'X Y'], $headers)->assertStatus(409)->assertJsonPath('errors.0.error_code', 'handle_taken');
        $this->postJson('/api/v6/creator/profile', ['handle' => 'bad handle!', 'display_name' => 'X Y'], $headers)->assertStatus(422);
        $this->postJson('/api/v6/creator/profile', ['handle' => 'ab', 'display_name' => 'X Y'], $headers)->assertStatus(422);
    }

    public function test_auto_approval_can_be_switched_on(): void
    {
        app(CreatorSettingsService::class)->save(['auto_approve_creators' => true]);
        $headers = $this->actingAsCustomer($this->seedUser());

        $this->postJson('/api/v6/creator/profile', ['handle' => 'instant_one', 'display_name' => 'Instant'], $headers)->assertOk()->assertJsonPath('content.data.status', 'approved');
    }

    public function test_a_pending_creator_cannot_upload_or_see_the_creator_tools(): void
    {
        $user = $this->seedUser();
        $this->seedCreator($user, CreatorProfile::STATUS_PENDING);
        $headers = $this->actingAsCustomer($user);

        $this->upload($headers)->assertForbidden()->assertJsonPath('errors.0.error_code', 'creator_not_approved');
        $this->getJson('/api/v6/creator/commissions', $headers)->assertForbidden();
        $this->getJson('/api/v6/creator/payouts', $headers)->assertForbidden();
    }

    public function test_an_uploaded_reel_waits_privately_for_moderation(): void
    {
        $creator = $this->seedCreator();
        $headers = $this->actingAsCustomer($creator->user);

        $response = $this->upload($headers, ['product_ids' => [$this->productId]])->assertOk();

        $this->assertSame('pending', $response->json('content.data.status'));
        $this->assertNull($response->json('content.data.video_url'));
        $reel = Reel::query()->findOrFail($response->json('content.data.id'));
        $this->assertTrue(Storage::disk('local')->exists($reel->private_video_path));
        $this->assertNull($reel->public_video_path);
        $this->assertSame(1, DB::table('drojio_reel_products')->where('reel_id', $reel->id)->count());

        $this->getJson('/api/v6/creator/reels/feed')->assertOk()->assertJsonCount(0, 'content.data');
        $this->assertStringNotContainsString($reel->private_video_path, $response->getContent());
    }

    public function test_upload_validation_rejects_non_video_overlong_and_over_tagged_reels(): void
    {
        $creator = $this->seedCreator();
        $headers = $this->actingAsCustomer($creator->user);

        $this->upload($headers, ['video' => UploadedFile::fake()->createWithContent('x.mp4', 'plain text, not a video')])->assertStatus(422);
        $this->upload($headers, ['duration_seconds' => 9999])->assertStatus(422);
        $this->upload($headers, ['product_ids' => [1, 2, 3]])->assertStatus(422);
        $this->upload($headers, ['product_ids' => [99999999]])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'product_unavailable');
        $this->assertSame(0, DB::table('drojio_reels')->count());
    }

    public function test_approval_publishes_the_video_and_puts_the_reel_in_the_feed(): void
    {
        $creator = $this->seedCreator();
        $reel = $this->approvedReel($creator, [$this->productId]);

        $feed = $this->getJson('/api/v6/creator/reels/feed')->assertOk();
        $item = $feed->json('content.data.0');

        $this->assertSame($reel->id, $item['id']);
        $this->assertStringContainsString('/reels/', $item['video_url']);
        $this->assertTrue(Storage::disk('public')->exists($reel->fresh()->public_video_path));
        $this->assertSame($this->productId, $item['products'][0]['id']);
        $this->assertSame($creator->handle, $item['creator']['handle']);
        $this->assertSame(1, $creator->fresh()->reel_count);
    }

    public function test_rejected_and_removed_reels_leave_the_feed_and_lose_their_public_file(): void
    {
        $creator = $this->seedCreator();
        $reel = $this->approvedReel($creator);
        $publicPath = $reel->public_video_path;

        app(ReelService::class)->reject($reel->id, 'Contains a watermark', 1);

        $this->getJson('/api/v6/creator/reels/feed')->assertOk()->assertJsonCount(0, 'content.data');
        $this->assertFalse(Storage::disk('public')->exists($publicPath));
        $this->assertSame(0, $creator->fresh()->reel_count);

        $second = $this->approvedReel($creator);
        $headers = $this->actingAsCustomer($creator->user);
        $this->deleteJson("/api/v6/creator/reels/{$second->id}", [], $headers)->assertNoContent();
        $this->getJson('/api/v6/creator/reels/feed')->assertJsonCount(0, 'content.data');
    }

    public function test_the_creator_sees_the_rejection_reason_on_their_own_reels(): void
    {
        $creator = $this->seedCreator();
        $reel = app(ReelService::class)->create($creator, $this->mp4(), null, ['duration_seconds' => 10])['reel'];
        app(ReelService::class)->reject($reel->id, 'Low quality', 1);

        $own = $this->getJson('/api/v6/creator/reels', $this->actingAsCustomer($creator->user))->assertOk();

        $this->assertSame('rejected', $own->json('content.data.0.status'));
        $this->assertSame('Low quality', $own->json('content.data.0.rejection_reason'));
    }

    public function test_product_tags_can_be_added_and_removed_only_by_the_owner_with_limits(): void
    {
        $creator = $this->seedCreator();
        $reel = $this->approvedReel($creator);
        $headers = $this->actingAsCustomer($creator->user);
        $second = $this->seedProduct($this->sellerId);
        $third = $this->seedProduct($this->sellerId);

        $tag = $this->postJson("/api/v6/creator/reels/{$reel->id}/products", ['product_id' => $this->productId], $headers)->assertOk()->json('content.data.tag_id');
        $this->postJson("/api/v6/creator/reels/{$reel->id}/products", ['product_id' => $this->productId], $headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'product_already_tagged');
        $this->postJson("/api/v6/creator/reels/{$reel->id}/products", ['product_id' => $second], $headers)->assertOk();
        $this->postJson("/api/v6/creator/reels/{$reel->id}/products", ['product_id' => $third], $headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'tag_limit_reached');
        $this->postJson("/api/v6/creator/reels/{$reel->id}/products", ['product_id' => 99999999], $headers)->assertStatus(422);

        $other = $this->actingAsCustomer($this->seedCreator()->user);
        $this->postJson("/api/v6/creator/reels/{$reel->id}/products", ['product_id' => $third], $other)->assertNotFound();
        $this->deleteJson("/api/v6/creator/reels/{$reel->id}/products/{$tag}", [], $other)->assertNotFound();

        $owner = $this->actingAsCustomer($creator->user);
        $this->deleteJson("/api/v6/creator/reels/{$reel->id}/products/{$tag}", [], $owner)->assertNoContent();
        $this->deleteJson("/api/v6/creator/reels/{$reel->id}/products/{$tag}", [], $owner)->assertNotFound();
    }

    public function test_views_are_deduplicated_but_shares_are_counted(): void
    {
        $reel = $this->approvedReel($this->seedCreator());

        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'view'])->assertOk()->assertJsonPath('content.data.counted', true);
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'view'])->assertOk()->assertJsonPath('content.data.counted', false);
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'share'])->assertOk();
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'share'])->assertOk();

        $reel->refresh();
        $this->assertSame(1, $reel->view_count);
        $this->assertSame(2, $reel->share_count);
    }

    public function test_likes_are_per_customer_idempotent_and_reversible(): void
    {
        $reel = $this->approvedReel($this->seedCreator());
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'like'])->assertUnauthorized();

        $headers = $this->bearerLike($this->seedUser());
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'like'], $headers)->assertOk()->assertJsonPath('content.data.counted', true);
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'like'], $headers)->assertOk()->assertJsonPath('content.data.counted', false);
        $this->assertSame(1, $reel->fresh()->like_count);

        $feed = $this->getJson('/api/v6/creator/reels/feed', $headers)->assertOk();
        $this->assertTrue($feed->json('content.data.0.liked'));

        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'unlike'], $headers)->assertOk();
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'unlike'], $headers)->assertOk()->assertJsonPath('content.data.counted', false);
        $this->assertSame(0, $reel->fresh()->like_count);
    }

    public function test_comments_need_a_customer_and_text(): void
    {
        $reel = $this->approvedReel($this->seedCreator());
        $headers = $this->bearerLike($this->seedUser());

        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'comment', 'comment' => 'Nice'])->assertUnauthorized();
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'comment'], $headers)->assertStatus(422);
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'comment', 'comment' => 'Nice one'], $headers)->assertOk();

        $this->assertSame(1, $reel->fresh()->comment_count);
    }

    public function test_a_product_click_must_be_for_a_tagged_product_and_unknown_events_are_refused(): void
    {
        $reel = $this->approvedReel($this->seedCreator(), [$this->productId]);

        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'product_click', 'product_id' => $this->productId])->assertOk();
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'product_click', 'product_id' => $this->seedProduct($this->sellerId)])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'product_not_tagged');
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'product_click'])->assertStatus(422);
        $this->postJson("/api/v6/creator/reels/{$reel->id}/events", ['type' => 'explode'])->assertStatus(422);
        $this->assertSame(1, $reel->fresh()->click_count);
    }

    public function test_events_on_a_reel_that_is_not_public_are_not_found(): void
    {
        $creator = $this->seedCreator();
        $pending = app(ReelService::class)->create($creator, $this->mp4(), null, ['duration_seconds' => 10])['reel'];

        $this->postJson("/api/v6/creator/reels/{$pending->id}/events", ['type' => 'view'])->assertNotFound();
    }

    public function test_following_updates_the_count_and_is_idempotent(): void
    {
        $creator = $this->seedCreator();
        $fan = $this->seedUser('fan');
        $headers = $this->actingAsCustomer($fan);

        $this->postJson("/api/v6/creator/profile/{$creator->id}/follow", [], $headers)->assertOk()->assertJsonPath('content.data.follower_count', 1);
        $this->postJson("/api/v6/creator/profile/{$creator->id}/follow", [], $headers)->assertOk()->assertJsonPath('content.data.follower_count', 1);

        $profile = $this->getJson("/api/v6/creator/profile/{$creator->id}", $this->bearerLike($fan))->assertOk();
        $this->assertTrue($profile->json('content.data.creator.is_following'));

        $this->deleteJson("/api/v6/creator/profile/{$creator->id}/follow", [], $this->actingAsCustomer($fan))->assertOk()->assertJsonPath('content.data.follower_count', 0);
        $this->deleteJson("/api/v6/creator/profile/{$creator->id}/follow", [], $this->actingAsCustomer($fan))->assertOk()->assertJsonPath('content.data.follower_count', 0);
    }

    public function test_a_creator_cannot_follow_themselves_and_unapproved_creators_are_hidden(): void
    {
        $creator = $this->seedCreator();
        $pending = $this->seedCreator(null, CreatorProfile::STATUS_PENDING);

        $this->postJson("/api/v6/creator/profile/{$creator->id}/follow", [], $this->actingAsCustomer($creator->user))->assertStatus(422)->assertJsonPath('errors.0.error_code', 'cannot_follow_yourself');
        $this->getJson("/api/v6/creator/profile/{$pending->id}")->assertNotFound();
        $this->postJson("/api/v6/creator/profile/{$pending->id}/follow", [], $this->actingAsCustomer($this->seedUser()))->assertNotFound();
    }

    public function test_the_dashboard_summarises_reels_and_a_zero_balance(): void
    {
        $creator = $this->seedCreator();
        $reel = $this->approvedReel($creator);
        $reel->update(['view_count' => 40, 'click_count' => 5]);

        $dashboard = $this->getJson('/api/v6/creator/dashboard', $this->actingAsCustomer($creator->user))->assertOk()->json('content.data');

        $this->assertSame(1, $dashboard['reels_by_status']['approved']);
        $this->assertSame(40, $dashboard['totals']['views']);
        $this->assertSame('0.00', $dashboard['balance']['available']);
        $this->assertSame(60, $dashboard['hold_days']);
        $this->assertSame($reel->id, $dashboard['top_reels'][0]['id']);

        $this->getJson('/api/v6/creator/dashboard', $this->actingAsCustomer($this->seedUser()))->assertNotFound();
    }
}
