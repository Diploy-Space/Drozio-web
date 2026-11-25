<?php

use App\Http\Controllers\RestAPI\v6\Customer\Creator\DashboardController;
use App\Http\Controllers\RestAPI\v6\Customer\Creator\ProfileController;
use App\Http\Controllers\RestAPI\v6\Customer\Creator\ReelController;
use App\Http\Controllers\RestAPI\v6\Vendor\AffiliateSettingController;
use Illuminate\Support\Facades\Route;

Route::prefix('creator')->middleware('feature:creator_commerce')->group(function () {
    Route::middleware('throttle:120,1')->group(function () {
        Route::get('reels/feed', [ReelController::class, 'getFeed']);
        Route::get('profile/{creatorId}', [ProfileController::class, 'find'])->whereNumber('creatorId');
        Route::post('reels/{reelId}/events', [ReelController::class, 'recordEvent'])->whereNumber('reelId');
    });

    Route::middleware('auth:api')->group(function () {
        Route::controller(ProfileController::class)->group(function () {
            Route::get('profile', 'getOwn');
            Route::post('profile', 'apply');
            Route::put('profile', 'update');
            Route::post('profile/{creatorId}/follow', 'follow')->whereNumber('creatorId');
            Route::delete('profile/{creatorId}/follow', 'unfollow')->whereNumber('creatorId');
        });

        Route::controller(ReelController::class)->group(function () {
            Route::get('reels', 'getOwn');
            Route::post('reels', 'upload')->middleware(['throttle:10,1', 'idempotent']);
            Route::delete('reels/{reelId}', 'delete')->whereNumber('reelId');
            Route::post('reels/{reelId}/products', 'addTag')->whereNumber('reelId');
            Route::delete('reels/{reelId}/products/{tagId}', 'removeTag')->whereNumber(['reelId', 'tagId']);
        });

        Route::controller(DashboardController::class)->group(function () {
            Route::get('dashboard', 'getDashboard');
            Route::get('commissions', 'getCommissions');
            Route::get('payouts', 'getPayouts');
            Route::post('payout-requests', 'requestPayout')->middleware('idempotent:required');
            Route::get('products/{productId}/affiliate-settings', 'getAffiliateSettings')->whereNumber('productId');
        });
    });
});

Route::middleware(['v6_seller_auth', 'feature:creator_commerce'])->prefix('drojio/vendor/products')->controller(AffiliateSettingController::class)->group(function () {
    Route::get('{productId}/affiliate-settings', 'get')->whereNumber('productId');
    Route::put('{productId}/affiliate-settings', 'save')->whereNumber('productId');
});
