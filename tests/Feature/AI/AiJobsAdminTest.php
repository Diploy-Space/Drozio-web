<?php

namespace Tests\Feature\AI;

use App\Models\Admin;
use App\Utils\Helpers;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Modules\AI\app\Services\New\Job\AiJobSettingsService;
use Modules\AI\app\Services\New\Job\AiUsageLedgerService;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\TestCase;

class AiJobsAdminTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;

    private Admin $admin;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        $this->admin = $this->requireFixture(Admin::query()->find(1), 'super admin');
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    private function validSettings(array $overrides = []): array
    {
        return $overrides + [
            'monthly_credits' => 250, 'image_job_credits' => 8, 'catalogue_job_credits' => 2, 'catalogue_job_cost' => 0.01,
            'max_regenerations' => 4, 'max_image_mb' => 6, 'image_output_size' => '1536x1024',
        ];
    }

    public function test_settings_are_saved_validated_and_audited(): void
    {
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.third-party.ai-setting.ai-jobs.settings.save'), $this->validSettings())->assertRedirect();

        $settings = app(AiJobSettingsService::class)->get();
        $this->assertSame(250, (int) $settings['monthly_credits']);
        $this->assertSame('1536x1024', $settings['image_output_size']);
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'ai_jobs.settings_updated')->count());

        $this->actingAs($this->admin, 'admin')
            ->post(route('admin.settings.third-party.ai-setting.ai-jobs.settings.save'), $this->validSettings(['image_output_size' => '99x99', 'max_image_mb' => 500]))
            ->assertSessionHasErrors(['image_output_size', 'max_image_mb']);
    }

    public function test_the_provider_key_is_stored_encrypted_and_kept_when_left_blank(): void
    {
        $payload = ['driver' => 'openai_images', 'model' => 'gpt-image-1', 'api_key' => 'sk-live-abc123', 'is_active' => 1, 'cost_per_job' => 0.04, 'currency' => 'usd', 'quality' => 'high'];
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.third-party.ai-setting.ai-jobs.provider.save'), $payload)->assertRedirect();

        $stored = DB::table('drojio_ai_provider_configs')->first();
        $this->assertNotSame('sk-live-abc123', $stored->api_key);
        $this->assertStringNotContainsString('abc123', $stored->api_key);
        $this->assertSame('USD', $stored->currency);

        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.third-party.ai-setting.ai-jobs.provider.save'), array_merge($payload, ['api_key' => '', 'model' => 'gpt-image-1.5']))->assertRedirect();

        $this->assertSame($stored->api_key, DB::table('drojio_ai_provider_configs')->value('api_key'));
        $this->assertSame('gpt-image-1.5', DB::table('drojio_ai_provider_configs')->value('model'));
    }

    public function test_the_provider_page_never_prints_the_key(): void
    {
        $payload = ['driver' => 'openai_images', 'model' => 'gpt-image-1', 'api_key' => 'sk-live-abc123', 'is_active' => 1, 'cost_per_job' => 0.04, 'currency' => 'USD'];
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.third-party.ai-setting.ai-jobs.provider.save'), $payload);

        $this->assertStringNotContainsString('sk-live-abc123', $this->actingAs($this->admin, 'admin')->get(route('admin.settings.third-party.ai-setting.ai-jobs.provider'))->getContent());
    }

    public function test_granting_credits_raises_the_vendors_allowance(): void
    {
        $sellerId = DB::table('sellers')->insertGetId([
            'f_name' => 'Grant', 'l_name' => 'Vendor', 'phone' => '017'.random_int(10000000, 99999999), 'email' => 'g'.uniqid().'@example.test',
            'password' => 'x', 'status' => 'approved', 'created_at' => now(), 'updated_at' => now(),
        ]);
        $before = app(AiUsageLedgerService::class)->getBalance($sellerId)['allowance'];

        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.third-party.ai-setting.ai-jobs.usage.grant'), ['seller_id' => $sellerId, 'credits' => 40, 'note' => 'Promo'])->assertRedirect();

        $this->assertSame($before + 40, app(AiUsageLedgerService::class)->getBalance($sellerId)['allowance']);
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'ai_jobs.credits_granted')->count());
    }

    public function test_granting_validates_the_vendor_and_amount(): void
    {
        $this->actingAs($this->admin, 'admin')->post(route('admin.settings.third-party.ai-setting.ai-jobs.usage.grant'), ['seller_id' => 99999999, 'credits' => 0])->assertSessionHasErrors(['seller_id', 'credits']);
    }
}
