<?php

namespace Modules\Wholesale\app\Providers;

use Illuminate\Foundation\Support\Providers\RouteServiceProvider as ServiceProvider;
use Illuminate\Support\Facades\Route;

class RouteServiceProvider extends ServiceProvider
{
    protected string $moduleNamespace = 'Modules\Wholesale\app\Http\Controllers';

    public function map(): void
    {
        $registerHostRoutes = function (): void {
            Route::prefix('api')
                ->middleware('api')
                ->namespace($this->moduleNamespace)
                ->group(module_path('Wholesale', '/routes/rest_api/v6/api.php'));

            Route::middleware('web')
                ->namespace($this->moduleNamespace)
                ->group(module_path('Wholesale', '/routes/admin.php'));
        };

        $hostDomain = config('app.host_domain');

        $hostDomain
            ? Route::domain($hostDomain)->group($registerHostRoutes)
            : $registerHostRoutes();
    }
}
