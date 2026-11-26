<?php

use App\Http\Controllers\RestAPI\v6\Vendor\Quick\OrderController;
use App\Http\Controllers\RestAPI\v6\Vendor\Quick\SettingsController;
use Illuminate\Support\Facades\Route;

Route::middleware(['v6_seller_auth', 'feature:quick_delivery'])->prefix('drojio/vendor/quick')->group(function () {
    Route::get('settings', [SettingsController::class, 'getSettings']);
    Route::put('settings', [SettingsController::class, 'updateSettings']);

    Route::controller(OrderController::class)->prefix('orders')->group(function () {
        Route::get('/', 'getList');
        Route::post('{orderId}/accept', 'accept')->whereNumber('orderId')->middleware('idempotent');
        Route::post('{orderId}/reject', 'reject')->whereNumber('orderId')->middleware('idempotent');
        Route::post('{orderId}/ready', 'ready')->whereNumber('orderId')->middleware('idempotent');
    });
});
