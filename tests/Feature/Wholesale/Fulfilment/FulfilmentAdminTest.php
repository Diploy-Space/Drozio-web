<?php

namespace Tests\Feature\Wholesale\Fulfilment;

use App\Models\Admin;
use App\Utils\Helpers;
use App\View\Composers\WebConfigComposer;
use Illuminate\Foundation\Testing\DatabaseTransactions;
use Illuminate\Pagination\Paginator;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\View;
use Modules\Wholesale\app\Models\Transporter;
use Modules\Wholesale\app\Services\New\SettingsService;
use Tests\Feature\Api\Support\InteractsWithApiTestEnvironment;
use Tests\Feature\Wholesale\Fulfilment\Concerns\SeedsWholesaleOrders;
use Tests\TestCase;

class FulfilmentAdminTest extends TestCase
{
    use DatabaseTransactions;
    use InteractsWithApiTestEnvironment;
    use SeedsWholesaleOrders;

    private Admin $admin;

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
        $this->seedWholesaleSettings();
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

    public function test_the_admin_screens_render_for_an_admin_only(): void
    {
        foreach (['admin.wholesale.fulfilment.index', 'admin.wholesale.fulfilment.transporters.index', 'admin.wholesale.fulfilment.settings.index'] as $name) {
            $this->asAdmin()->get(route($name))->assertOk();
        }

        auth('admin')->logout();
        $this->get(route('admin.wholesale.fulfilment.index'))->assertRedirect();
    }

    public function test_the_fulfilment_list_filters_by_method_and_search(): void
    {
        [$this->sellerId] = $this->seedSeller();
        $buyer = $this->seedBuyer();
        $orderId = $this->seedWholesaleOrder($buyer);
        DB::table('drojio_wholesale_fulfilments')->insert(['order_id' => $orderId, 'seller_id' => $this->sellerId, 'method' => 'local_transport', 'status' => 'dispatched', 'lr_number' => 'LR-FIND-ME', 'created_at' => now(), 'updated_at' => now()]);

        $this->asAdmin()->get(route('admin.wholesale.fulfilment.index', ['searchValue' => 'LR-FIND-ME']))->assertOk()->assertSee('LR-FIND-ME');
        $this->asAdmin()->get(route('admin.wholesale.fulfilment.index', ['method' => 'warehouse_pickup']))->assertOk()->assertDontSee('LR-FIND-ME');
    }

    public function test_transporters_can_be_created_validated_edited_toggled_and_deleted(): void
    {
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.transporters.save'), ['name' => ''])->assertSessionHasErrors('name');
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.transporters.save'), ['name' => 'Gati', 'phone' => 'bad'])->assertSessionHasErrors('phone');
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.transporters.save'), ['name' => 'Gati', 'phone' => '9811100000'])->assertRedirect();

        $transporter = Transporter::query()->where('name', 'Gati')->firstOrFail();
        $this->assertNull($transporter->seller_id);

        $this->asAdmin()->post(route('admin.wholesale.fulfilment.transporters.save', $transporter->id), ['name' => 'Gati Ltd'])->assertRedirect();
        $this->assertSame('Gati Ltd', $transporter->fresh()->name);

        $this->asAdmin()->post(route('admin.wholesale.fulfilment.transporters.toggle', $transporter->id))->assertRedirect();
        $this->assertFalse($transporter->fresh()->is_active);

        $this->asAdmin()->delete(route('admin.wholesale.fulfilment.transporters.delete', $transporter->id))->assertRedirect();
        $this->assertNull(Transporter::query()->find($transporter->id));
        $this->assertGreaterThanOrEqual(4, DB::table('drojio_audit_logs')->where('action', 'like', 'wholesale_transporter.%')->count());
    }

    public function test_settings_are_validated_saved_and_audited(): void
    {
        $payload = ['enabled_methods' => ['warehouse_pickup'], 'pickup_hold_days' => 14, 'warehouse_name' => 'North Hub', 'warehouse_address' => '9 Ring Road', 'warehouse_phone' => '9811100000', 'max_dispatch_document_mb' => 8, 'advance_percent' => 30, 'max_receipt_mb' => 4];

        $this->asAdmin()->post(route('admin.wholesale.fulfilment.settings.save'), array_merge($payload, ['pickup_hold_days' => 400]))->assertSessionHasErrors('pickup_hold_days');
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.settings.save'), array_merge($payload, ['enabled_methods' => ['teleport']]))->assertSessionHasErrors('enabled_methods.0');
        $this->asAdmin()->post(route('admin.wholesale.fulfilment.settings.save'), $payload)->assertRedirect();

        $settings = app(SettingsService::class)->get();
        $this->assertSame(['warehouse_pickup'], $settings['enabled_methods']);
        $this->assertSame(14, (int) $settings['pickup_hold_days']);
        $this->assertTrue(app(SettingsService::class)->isMethodEnabled('warehouse_pickup'));
        $this->assertFalse(app(SettingsService::class)->isMethodEnabled('local_transport'));
        $this->assertSame(1, DB::table('drojio_audit_logs')->where('action', 'wholesale_settings.updated')->count());
    }
}
