<?php

use App\Http\Controllers\RestAPI\v6\Customer\Quick\StoreController;
use App\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;

Route::middleware(['feature:quick_delivery', 'throttle:'.RouteServiceProvider::LIMITER_PUBLIC_WRITE])->prefix('quick')->group(function () {
    Route::post('serviceability', [StoreController::class, 'checkServiceability']);

    Route::controller(StoreController::class)->group(function () {
        Route::get('stores', 'getList');
        Route::get('stores/{storeId}', 'find')->whereNumber('storeId');
        Route::get('stores/{storeId}/products', 'getProducts')->whereNumber('storeId');
        Route::get('products/{productId}', 'findProduct')->whereNumber('productId');
    });
});
