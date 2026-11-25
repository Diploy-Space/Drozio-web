<?php

use App\Http\Controllers\RestAPI\v6\Customer\Quick\CartController;
use App\Http\Controllers\RestAPI\v6\Customer\Quick\OrderController;
use App\Http\Controllers\RestAPI\v6\Customer\Quick\StoreController;
use App\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Broadcast;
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

Route::middleware(['auth:api', 'feature:quick_delivery'])->prefix('quick')->group(function () {
    Route::controller(CartController::class)->group(function () {
        Route::get('cart', 'getCart');
        Route::post('cart/items', 'addItem')->middleware('idempotent');
        Route::patch('cart/items/{itemId}', 'updateItem')->whereNumber('itemId');
        Route::delete('cart/items/{itemId}', 'removeItem')->whereNumber('itemId');
        Route::post('checkout/quote', 'quote');
    });
});

Route::middleware(['auth:api', 'feature:quick_delivery'])->prefix('quick/orders')->controller(OrderController::class)->group(function () {
    Route::post('/', 'place')->middleware('idempotent:required');
    Route::get('/', 'getList');
    Route::get('{orderId}', 'find')->whereNumber('orderId');
    Route::get('{orderId}/timeline', 'getTimeline')->whereNumber('orderId');
    Route::get('{orderId}/live-location', 'getLiveLocation')->whereNumber('orderId')->middleware('throttle:60,1');
    Route::post('{orderId}/cancel', 'cancel')->whereNumber('orderId')->middleware('idempotent');
});

Broadcast::routes(['middleware' => ['auth:api', 'feature:quick_delivery']]);
