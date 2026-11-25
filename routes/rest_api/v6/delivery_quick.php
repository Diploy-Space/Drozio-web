<?php

use App\Http\Controllers\RestAPI\v6\Deliveryman\Quick\AvailabilityController;
use App\Http\Controllers\RestAPI\v6\Deliveryman\Quick\OfferController;
use App\Http\Controllers\RestAPI\v6\Deliveryman\Quick\TaskController;
use App\Providers\RouteServiceProvider;
use Illuminate\Support\Facades\Route;

Route::middleware(['v6_delivery_man_auth', 'feature:rider_assignment'])->prefix('delivery')->group(function () {
    Route::get('availability', [AvailabilityController::class, 'get']);
    Route::put('availability', [AvailabilityController::class, 'update']);

    Route::controller(OfferController::class)->prefix('offers')->group(function () {
        Route::get('/', 'getList');
        Route::post('{offerId}/accept', 'accept')->whereNumber('offerId')->middleware('idempotent');
        Route::post('{offerId}/reject', 'reject')->whereNumber('offerId');
    });

    Route::controller(TaskController::class)->prefix('tasks')->whereNumber('taskId')->group(function () {
        Route::get('{taskId}', 'find');
        Route::post('{taskId}/arrived-pickup', 'arrivedPickup');
        Route::post('{taskId}/pickup-confirm', 'pickupConfirm')->middleware('throttle:'.RouteServiceProvider::LIMITER_AUTH_OTP_VERIFY);
        Route::post('{taskId}/location', 'location')->middleware('throttle:30,1');
        Route::post('{taskId}/delivery-otp/verify', 'verifyDeliveryOtp')->middleware('throttle:'.RouteServiceProvider::LIMITER_AUTH_OTP_VERIFY);
        Route::post('{taskId}/proof', 'proof');
    });
});
