<?php

namespace Modules\Wholesale\app\Providers;

use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Facades\Event;
use Illuminate\Support\ServiceProvider;
use Modules\Courier\app\Events\ShipmentStatusUpdated;
use Modules\Wholesale\app\Console\ExpireWarehousePickups;
use Modules\Wholesale\app\Listeners\CourierStatusListener;

class FulfilmentServiceProvider extends ServiceProvider
{
    protected string $moduleName = 'Wholesale';

    protected string $moduleNameLower = 'wholesale';

    public function boot(): void
    {
        $this->commands([ExpireWarehousePickups::class]);
        $this->callAfterResolving(Schedule::class, function (Schedule $schedule) {
            $schedule->command('wholesale:expire-pickups')->hourly();
        });
        Event::listen(ShipmentStatusUpdated::class, CourierStatusListener::class);
        $this->loadMigrationsFrom(module_path($this->moduleName, 'database/migrations'));
        $this->loadViewsFrom(module_path($this->moduleName, 'resources/views'), $this->moduleNameLower);
    }

    public function register(): void
    {
        $this->app->register(RouteServiceProvider::class);
    }
}
