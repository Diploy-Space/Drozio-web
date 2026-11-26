<?php

namespace Tests\Feature\AI;

use App\Services\New\Platform\FeatureFlagService;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Queue;
use Illuminate\Support\Facades\Storage;
use Illuminate\Support\Facades\URL;
use Illuminate\Testing\TestResponse;
use Modules\AI\app\Jobs\ProcessAiCatalogueJob;
use Modules\AI\app\Jobs\ProcessAiImageJob;
use Modules\AI\app\Models\AiProviderConfig;
use Modules\AI\app\Services\New\Job\AiJobSettingsService;
use Modules\AI\app\Services\New\Job\AiProviderConfigService;
use Modules\AI\app\Services\New\Job\CatalogueJobProcessor;
use Modules\AI\app\Services\New\Job\ImageJobProcessor;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\TestCase;

class AiJobsFlowTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;

    private int $sellerId;

    private array $headers;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();

        $flags = app(FeatureFlagService::class);

        foreach (['ai_image_enhancement', 'ai_smart_catalogue'] as $key) {
            $flags->updateStatus($flags->findBy(['flag_key' => $key])->id, true);
        }

        app(AiJobSettingsService::class)->save(['monthly_credits' => 100, 'image_job_credits' => 5, 'catalogue_job_credits' => 1, 'max_regenerations' => 2]);
        [$this->sellerId, $this->headers] = $this->seedSeller();
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function seedSeller(): array
    {
        $token = str_repeat('a', 40).uniqid();
        $id = DB::table('sellers')->insertGetId([
            'f_name' => 'Ai', 'l_name' => 'Vendor', 'phone' => '017'.random_int(10000000, 99999999), 'email' => 'a'.uniqid().'@example.test',
            'password' => 'x', 'status' => 'approved', 'auth_token' => $token, 'created_at' => now(), 'updated_at' => now(),
        ]);

        return [$id, ['Authorization' => 'Bearer '.$token]];
    }

    private function configureImageProvider(): void
    {
        app(AiProviderConfigService::class)->save(AiProviderConfig::CAPABILITY_IMAGE_ENHANCEMENT, AiProviderConfigService::DRIVER_OPENAI_IMAGES, [
            'model' => 'gpt-image-1', 'api_key' => 'sk-test-secret', 'is_active' => true, 'cost_per_job' => 0.04, 'currency' => 'USD',
        ]);
    }

    private function configureTextProvider(): void
    {
        DB::table('ai_settings')->where('ai_name', 'Claude')->delete();
        DB::table('ai_settings')->update(['status' => 0]);
        DB::table('ai_settings')->insert(['ai_name' => 'Claude', 'api_key' => 'claude-test-key', 'status' => 1, 'created_at' => now(), 'updated_at' => now()]);
        Cache::forget('active_ai_provider');
    }

    private function pngBytes(): string
    {
        $image = imagecreatetruecolor(64, 64);
        imagefill($image, 0, 0, imagecolorallocate($image, 200, 30, 30));
        ob_start();
        imagepng($image);

        return (string) ob_get_clean();
    }

    private function fakeImageProvider(int $status = 200): void
    {
        Http::fake(['api.openai.com/*' => $status === 200
            ? Http::response(['data' => [['b64_json' => base64_encode($this->pngBytes())]]], 200)
            : Http::response(['error' => ['message' => 'Rate limited']], $status)]);
    }

    private function createImageJob(array $extra = []): TestResponse
    {
        return $this->post('/api/v6/drojio/vendor/ai/image-jobs', $extra + [
            'image' => UploadedFile::fake()->image('product.png', 300, 300),
            'mode' => 'white_background',
        ], $this->headers + ['Idempotency-Key' => 'img-'.uniqid().'-key', 'Accept' => 'application/json']);
    }

    private function runImageJob(int $jobId): void
    {
        app(ImageJobProcessor::class)->process($jobId);
    }

    private function balance(): array
    {
        return $this->getJson('/api/v6/drojio/vendor/ai/usage', $this->headers)->assertOk()->json('content.data.balance');
    }

    public function test_image_enhancement_is_refused_until_a_provider_is_configured(): void
    {
        $this->createImageJob()->assertStatus(422)->assertJsonPath('errors.0.error_code', 'provider_not_configured');

        $this->assertSame(0, DB::table('drojio_ai_jobs')->count());
        $this->assertSame(0, $this->balance()['used']);
    }

    public function test_creating_an_image_job_holds_credits_keeps_the_original_private_and_queues_work(): void
    {
        Queue::fake();
        $this->configureImageProvider();

        $response = $this->createImageJob()->assertOk();

        $this->assertSame('queued', $response->json('content.data.status'));
        $this->assertSame(5, $this->balance()['used']);
        Queue::assertPushed(ProcessAiImageJob::class, 1);

        $asset = DB::table('drojio_media_assets')->where('kind', 'original')->first();
        $this->assertSame('local', $asset->disk);
        $this->assertTrue(Storage::disk('local')->exists($asset->path));
        $this->assertFalse(Storage::disk('public')->exists($asset->path));
        $this->assertSame(hash('sha256', Storage::disk('local')->get($asset->path)), $asset->checksum);
    }

    public function test_a_successful_run_produces_a_private_draft_and_preserves_the_original(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        $this->fakeImageProvider();
        $jobId = $this->createImageJob()->json('content.data.id');
        $originalChecksum = DB::table('drojio_media_assets')->where('kind', 'original')->value('checksum');

        $this->runImageJob($jobId);

        $job = $this->getJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}", $this->headers)->assertOk();
        $this->assertSame('completed', $job->json('content.data.status'));
        $this->assertSame(100, $job->json('content.data.progress'));
        $this->assertTrue($job->json('content.data.is_draft'));
        $this->assertNotNull($job->json('content.data.draft_url'));
        $this->assertNull($job->json('content.data.published'));

        $this->assertSame($originalChecksum, DB::table('drojio_media_assets')->where('kind', 'original')->value('checksum'));
        $this->assertSame(1, DB::table('drojio_media_assets')->where('kind', 'generated')->count());
        $this->assertEqualsWithDelta(0.04, (float) DB::table('drojio_ai_jobs')->where('id', $jobId)->value('cost_amount'), 0.0001);
        Http::assertSent(fn ($request) => str_contains($request->url(), 'images/edits') && $request->hasHeader('Authorization', 'Bearer sk-test-secret'));
    }

    public function test_a_provider_failure_marks_the_job_failed_and_refunds_the_credits(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        $this->fakeImageProvider(429);
        $jobId = $this->createImageJob()->json('content.data.id');

        $this->runImageJob($jobId);

        $job = $this->getJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}", $this->headers)->assertOk();
        $this->assertSame('failed', $job->json('content.data.status'));
        $this->assertSame('provider_http_429', $job->json('content.data.error.code'));
        $this->assertNull($job->json('content.data.draft_url'));
        $this->assertSame(0, $this->balance()['used']);
        $this->assertSame(['debit', 'refund'], DB::table('drojio_ai_usage_ledger')->orderBy('id')->pluck('entry_type')->all());
    }

    public function test_the_provider_key_never_leaves_the_server(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        $this->fakeImageProvider();
        $jobId = $this->createImageJob()->json('content.data.id');
        $this->runImageJob($jobId);

        $body = $this->getJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}", $this->headers)->getContent().$this->getJson('/api/v6/drojio/vendor/ai/usage', $this->headers)->getContent();

        $this->assertStringNotContainsString('sk-test-secret', $body);
        $this->assertNotSame('sk-test-secret', DB::table('drojio_ai_provider_configs')->value('api_key'));
    }

    public function test_credits_are_enforced_before_any_work_starts(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        app(AiJobSettingsService::class)->save(['monthly_credits' => 7]);

        $this->createImageJob()->assertOk();
        $this->createImageJob()->assertStatus(422)->assertJsonPath('errors.0.error_code', 'insufficient_credits');

        $this->assertSame(1, DB::table('drojio_ai_jobs')->count());
        $this->assertSame(1, DB::table('drojio_media_assets')->count());
        $this->assertSame(5, $this->balance()['used']);
    }

    public function test_a_non_image_upload_is_rejected(): void
    {
        Queue::fake();
        $this->configureImageProvider();

        $this->createImageJob(['image' => UploadedFile::fake()->createWithContent('product.png', 'not really an image')])->assertStatus(422);

        $this->assertSame(0, DB::table('drojio_ai_jobs')->count());
    }

    public function test_regeneration_is_limited_and_charged_each_time(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        $this->fakeImageProvider();
        $jobId = $this->createImageJob()->json('content.data.id');

        $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/regenerate", [], $this->headers + ['Idempotency-Key' => 'regen-a-'.uniqid()])
            ->assertStatus(422)->assertJsonPath('errors.0.error_code', 'job_not_regenerable');

        $this->runImageJob($jobId);

        foreach ([1, 2] as $round) {
            $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/regenerate", [], $this->headers + ['Idempotency-Key' => 'regen-'.$round.'-'.uniqid()])
                ->assertOk()->assertJsonPath('content.data.status', 'queued')->assertJsonPath('content.data.regenerate_count', $round);
            $this->runImageJob($jobId);
        }

        $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/regenerate", [], $this->headers + ['Idempotency-Key' => 'regen-c-'.uniqid()])
            ->assertStatus(422)->assertJsonPath('errors.0.error_code', 'regeneration_limit_reached');

        $this->assertSame(15, $this->balance()['used']);
        $this->assertSame(3, DB::table('drojio_media_assets')->where('kind', 'generated')->count());
    }

    public function test_approval_publishes_the_image_and_attaches_it_to_the_product_only_then(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        $this->fakeImageProvider();
        $productId = DB::table('products')->insertGetId([
            'business_module' => 'retail', 'added_by' => 'seller', 'user_id' => $this->sellerId, 'name' => 'Milk', 'slug' => 'milk-'.uniqid(),
            'product_type' => 'physical', 'unit_price' => 10, 'current_stock' => 5, 'status' => 1, 'images' => '[]', 'thumbnail' => 'old.png',
            'category_ids' => '[]', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $jobId = $this->createImageJob(['product_id' => $productId])->assertOk()->json('content.data.id');

        $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/approve", [], $this->headers + ['Idempotency-Key' => 'appr-early-'.uniqid()])
            ->assertStatus(422)->assertJsonPath('errors.0.error_code', 'job_not_ready_for_approval');

        $this->runImageJob($jobId);
        $this->assertSame('[]', DB::table('products')->where('id', $productId)->value('images'));

        $approved = $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/approve", ['apply_to' => 'gallery'], $this->headers + ['Idempotency-Key' => 'appr-ok-'.uniqid()])->assertOk();

        $this->assertSame('approved', $approved->json('content.data.status'));
        $this->assertFalse($approved->json('content.data.is_draft'));
        $name = $approved->json('content.data.published.image_name');
        $this->assertTrue(Storage::disk('public')->exists('product/'.$name));
        $images = json_decode(DB::table('products')->where('id', $productId)->value('images'), true);
        $this->assertSame($name, $images[0]['image_name']);
        $this->assertSame('old.png', DB::table('products')->where('id', $productId)->value('thumbnail'));

        $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/approve", ['apply_to' => 'gallery'], $this->headers + ['Idempotency-Key' => 'appr-again-'.uniqid()])->assertOk();
        $this->assertCount(1, json_decode(DB::table('products')->where('id', $productId)->value('images'), true));
    }

    public function test_a_job_cannot_be_attached_to_someone_elses_product(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        [$otherId] = $this->seedSeller();
        $productId = DB::table('products')->insertGetId([
            'business_module' => 'retail', 'added_by' => 'seller', 'user_id' => $otherId, 'name' => 'Other', 'slug' => 'other-'.uniqid(),
            'product_type' => 'physical', 'unit_price' => 10, 'current_stock' => 5, 'status' => 1, 'images' => '[]', 'category_ids' => '[]',
            'created_at' => now(), 'updated_at' => now(),
        ]);

        $this->createImageJob(['product_id' => $productId])->assertStatus(422)->assertJsonPath('errors.0.error_code', 'product_not_found');
        $this->assertSame(0, DB::table('drojio_ai_jobs')->count());
    }

    public function test_other_vendors_cannot_see_jobs_or_download_files(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        $this->fakeImageProvider();
        $jobId = $this->createImageJob()->json('content.data.id');
        $this->runImageJob($jobId);
        $assetId = DB::table('drojio_media_assets')->where('kind', 'generated')->value('id');
        [, $stranger] = $this->seedSeller();

        $this->getJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}", $stranger)->assertNotFound();
        $this->getJson("/api/v6/drojio/vendor/ai/assets/{$assetId}", $stranger)->assertNotFound();
        $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/regenerate", [], $stranger)->assertNotFound();
        $this->postJson("/api/v6/drojio/vendor/ai/jobs/{$jobId}/approve", [], $stranger)->assertNotFound();

        $owner = $this->get("/api/v6/drojio/vendor/ai/assets/{$assetId}", $this->headers)->assertOk();
        $this->assertSame('image/png', $owner->headers->get('Content-Type'));
        $this->assertStringContainsString('private', $owner->headers->get('Cache-Control'));
        $this->assertStringContainsString('no-store', $owner->headers->get('Cache-Control'));
    }

    public function test_the_signed_original_url_works_only_with_a_valid_signature_and_only_for_originals(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        $this->fakeImageProvider();
        $jobId = $this->createImageJob()->json('content.data.id');
        $this->runImageJob($jobId);
        $originalId = DB::table('drojio_media_assets')->where('kind', 'original')->value('id');
        $generatedId = DB::table('drojio_media_assets')->where('kind', 'generated')->value('id');

        $this->get(URL::temporarySignedRoute('ai.assets.signed', now()->addMinutes(5), ['assetId' => $originalId]))->assertOk();
        $this->get("/api/v6/ai/assets/{$originalId}/signed")->assertForbidden();
        $this->get(URL::temporarySignedRoute('ai.assets.signed', now()->addMinutes(5), ['assetId' => $generatedId]))->assertNotFound();
        $this->get(URL::temporarySignedRoute('ai.assets.signed', now()->subMinute(), ['assetId' => $originalId]))->assertForbidden();
    }

    public function test_the_feature_flags_gate_each_family(): void
    {
        $flags = app(FeatureFlagService::class);
        $flags->updateStatus($flags->findBy(['flag_key' => 'ai_image_enhancement'])->id, false);
        $flags->updateStatus($flags->findBy(['flag_key' => 'ai_smart_catalogue'])->id, false);

        $this->createImageJob()->assertForbidden();
        $this->postJson('/api/v6/drojio/vendor/ai/catalogue-jobs', ['notes' => 'x'], $this->headers)->assertForbidden();
        $this->getJson('/api/v6/drojio/vendor/ai/usage', $this->headers)->assertOk();
    }

    public function test_a_catalogue_draft_is_generated_matched_to_a_category_and_editable_before_approval(): void
    {
        Queue::fake();
        $this->configureTextProvider();
        $categoryId = DB::table('categories')->insertGetId(['name' => 'Dairy Products', 'slug' => 'dairy-products-'.uniqid(), 'parent_id' => 0, 'position' => 0, 'priority' => 1, 'home_status' => 0, 'created_at' => now(), 'updated_at' => now()]);
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => "```json\n".json_encode([
            'title' => 'Fresh Full Cream Milk 1L', 'description' => 'Pasteurised full cream milk in a one litre carton.', 'category' => 'Dairy Products',
            'brand' => null, 'attributes' => [['name' => 'Volume', 'value' => '1 L'], ['name' => '', 'value' => 'ignored']],
            'extracted' => ['size' => '1 L', 'unexpected' => 'dropped'], 'tags' => ['milk', 'dairy'], 'confidence' => 0.92,
        ])."\n```"]]], 200)]);

        $response = $this->post('/api/v6/drojio/vendor/ai/catalogue-jobs', ['notes' => 'One litre full cream milk carton'], $this->headers + ['Idempotency-Key' => 'cat-'.uniqid().'-key', 'Accept' => 'application/json'])->assertOk();
        $jobId = $response->json('content.data.id');
        Queue::assertPushed(ProcessAiCatalogueJob::class, 1);

        app(CatalogueJobProcessor::class)->process($jobId);

        $draft = $this->getJson("/api/v6/drojio/vendor/ai/catalogue-jobs/{$jobId}", $this->headers)->assertOk()->json('content.data.draft');
        $this->assertSame('Fresh Full Cream Milk 1L', $draft['title']);
        $this->assertSame($categoryId, $draft['category']['id']);
        $this->assertSame([['name' => 'Volume', 'value' => '1 L']], $draft['attributes']);
        $this->assertSame(['size' => '1 L'], $draft['extracted']);
        $this->assertSame(1, DB::table('drojio_ai_usage_ledger')->where('kind', 'catalogue')->count());

        $this->patchJson("/api/v6/drojio/vendor/ai/catalogue-jobs/{$jobId}", ['title' => 'x'], $this->headers)->assertStatus(422);
        $this->patchJson("/api/v6/drojio/vendor/ai/catalogue-jobs/{$jobId}", ['category_id' => 99999999], $this->headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'category_not_found');
        $edited = $this->patchJson("/api/v6/drojio/vendor/ai/catalogue-jobs/{$jobId}", ['title' => 'Fresh Milk 1 Litre', 'tags' => ['milk']], $this->headers)->assertOk();
        $this->assertSame('Fresh Milk 1 Litre', $edited->json('content.data.draft.title'));
        $this->assertTrue($edited->json('content.data.draft.edited_by_vendor'));

        $approved = $this->postJson("/api/v6/drojio/vendor/ai/catalogue-jobs/{$jobId}/approve", [], $this->headers + ['Idempotency-Key' => 'cat-appr-'.uniqid()])->assertOk();
        $this->assertSame('approved', $approved->json('content.data.status'));
        $this->patchJson("/api/v6/drojio/vendor/ai/catalogue-jobs/{$jobId}", ['title' => 'Late edit'], $this->headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'job_not_editable');
    }

    public function test_an_unusable_ai_reply_fails_the_catalogue_job_and_refunds(): void
    {
        Queue::fake();
        $this->configureTextProvider();
        Http::fake(['api.anthropic.com/*' => Http::response(['content' => [['type' => 'text', 'text' => 'Sorry, I cannot help with that.']]], 200)]);

        $jobId = $this->post('/api/v6/drojio/vendor/ai/catalogue-jobs', ['notes' => 'A thing'], $this->headers + ['Idempotency-Key' => 'cat-bad-'.uniqid(), 'Accept' => 'application/json'])->json('content.data.id');
        app(CatalogueJobProcessor::class)->process($jobId);

        $job = $this->getJson("/api/v6/drojio/vendor/ai/catalogue-jobs/{$jobId}", $this->headers)->assertOk();
        $this->assertSame('failed', $job->json('content.data.status'));
        $this->assertSame('unparseable_output', $job->json('content.data.error.code'));
        $this->assertSame(0, $this->balance()['used']);
    }

    public function test_a_catalogue_job_needs_something_to_analyse(): void
    {
        Queue::fake();
        $this->configureTextProvider();

        $this->postJson('/api/v6/drojio/vendor/ai/catalogue-jobs', [], $this->headers)->assertStatus(422)->assertJsonPath('errors.0.error_code', 'nothing_to_analyse');
    }

    public function test_usage_shows_only_the_vendors_own_balance_and_entries(): void
    {
        Queue::fake();
        $this->configureImageProvider();
        [, $other] = $this->seedSeller();
        $this->createImageJob()->assertOk();

        $mine = $this->getJson('/api/v6/drojio/vendor/ai/usage', $this->headers)->assertOk();
        $theirs = $this->getJson('/api/v6/drojio/vendor/ai/usage', $other)->assertOk();

        $this->assertSame(5, $mine->json('content.data.balance.used'));
        $this->assertSame(95, $mine->json('content.data.balance.remaining'));
        $this->assertCount(1, $mine->json('content.data.entries'));
        $this->assertSame(0, $theirs->json('content.data.balance.used'));
        $this->assertCount(0, $theirs->json('content.data.entries'));
        $this->assertSame(5, $mine->json('content.data.credit_costs.image_job'));
    }

    public function test_the_ledger_cannot_be_rewritten(): void
    {
        $entry = \Modules\AI\app\Models\AiUsageEntry::query()->create(['seller_id' => $this->sellerId, 'kind' => 'image', 'entry_type' => 'debit', 'credits' => 5, 'currency' => 'USD']);

        $this->expectException(\LogicException::class);
        $entry->update(['credits' => 0]);
    }
}
