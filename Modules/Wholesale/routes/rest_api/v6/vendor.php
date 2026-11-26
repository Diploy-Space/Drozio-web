<?php

use Illuminate\Support\Facades\Route;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Vendor\FulfilmentController;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Vendor\ShiprocketController;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Vendor\WarehousePickupController;

Route::middleware(['v6_seller_auth', 'feature:wholesale_fulfilment'])->prefix('wholesale')->group(function () {
    Route::get('transporters', [FulfilmentController::class, 'getTransporters']);

    Route::prefix('orders/{orderId}')->whereNumber('orderId')->group(function () {
        Route::get('fulfilment-options', [FulfilmentController::class, 'getOptions']);
        Route::post('fulfilment', [FulfilmentController::class, 'select'])->middleware('idempotent');
        Route::post('local-dispatch', [FulfilmentController::class, 'localDispatch'])->middleware('idempotent');
        Route::get('dispatch-document', [FulfilmentController::class, 'dispatchDocument']);

        Route::post('shiprocket/quote', [ShiprocketController::class, 'quote']);
        Route::post('shiprocket/book', [ShiprocketController::class, 'book'])->middleware('idempotent');

        Route::post('warehouse-pickup', [WarehousePickupController::class, 'schedule'])->middleware('idempotent');
        Route::post('warehouse-pickup/{pickupId}/release', [WarehousePickupController::class, 'release'])->whereNumber('pickupId')->middleware('idempotent');
    });
});
