<?php

namespace Tests\Feature\Platform;

use App\Models\Admin;
use App\Utils\Helpers;
use App\View\Composers\WebConfigComposer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\View;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\TestCase;

class AdminScreensRenderTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;

    protected function setUp(): void
    {
        $this->skipWhenApiDatabaseUnavailable();

        parent::setUp();

        Cache::flush();
        Helpers::resetMemo();
        $this->rememberLanguageFiles();
        Paginator::useBootstrap();
        Helpers::currency_load();
        View::share('language', getWebConfig(name: 'language') ?? []);
        View::composer('*', WebConfigComposer::class);
    }

    protected function tearDown(): void
    {
        $this->restoreLanguageFiles();

        parent::tearDown();
    }

    public static function screens(): array
    {
        return [
            'feature flags' => ['admin.settings.platform.feature-flags.index'],
            'audit logs' => ['admin.settings.platform.audit-logs.index'],
            'webhook events' => ['admin.settings.platform.webhook-events.index'],
            'queue monitor' => ['admin.settings.platform.queue-monitor.index'],
            'service zones' => ['admin.settings.quick-delivery.zones.index'],
            'quick stores' => ['admin.settings.quick-delivery.stores.index'],
            'quick store form' => ['admin.settings.quick-delivery.stores.form'],
            'escalation steps' => ['admin.settings.quick-delivery.escalation-steps.index'],
            'escalation providers' => ['admin.settings.quick-delivery.escalation-providers.index'],
            'escalation history' => ['admin.settings.quick-delivery.escalation-history.index'],
            'quick riders' => ['admin.settings.quick-delivery.riders.index'],
            'dispatch board' => ['admin.settings.quick-delivery.dispatch-board.index'],
            'ai job settings' => ['admin.settings.third-party.ai-setting.ai-jobs.settings'],
            'ai image provider' => ['admin.settings.third-party.ai-setting.ai-jobs.provider'],
            'ai usage' => ['admin.settings.third-party.ai-setting.ai-jobs.usage'],
            'creators' => ['admin.settings.creator.creators.index'],
            'reels moderation' => ['admin.settings.creator.reels.index'],
            'creator payouts' => ['admin.settings.creator.payouts.index'],
            'creator settings' => ['admin.settings.creator.settings.index'],
        ];
    }

    #[DataProvider('screens')]
    public function test_each_admin_screen_renders_for_the_super_admin(string $routeName): void
    {
        $admin = $this->requireFixture(Admin::query()->find(1), 'super admin');

        $this->actingAs($admin, 'admin')->get(route($routeName))->assertOk();
    }
}
