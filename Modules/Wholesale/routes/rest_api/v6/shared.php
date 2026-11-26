<?php

use Illuminate\Support\Facades\Route;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Shared\ShipmentController;

Route::middleware('feature:wholesale_fulfilment')->prefix('wholesale/orders/{orderId}')->whereNumber('orderId')->group(function () {
    Route::get('shipment', [ShipmentController::class, 'show']);
});
