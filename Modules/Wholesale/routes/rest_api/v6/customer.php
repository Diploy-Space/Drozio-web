<?php

use Illuminate\Support\Facades\Route;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Customer\GrnController;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Customer\PaymentController;

Route::middleware(['auth:api', 'feature:wholesale_grn'])->prefix('wholesale')->group(function () {
    Route::post('orders/{orderId}/grns', [GrnController::class, 'create'])->whereNumber('orderId')->middleware('idempotent');
    Route::post('grns/{grnId}/submit', [GrnController::class, 'submit'])->whereNumber('grnId')->middleware('idempotent');
    Route::post('grns/{grnId}/disputes', [GrnController::class, 'dispute'])->whereNumber('grnId')->middleware('idempotent');
});

Route::middleware(['auth:api', 'feature:wholesale_payment_verification'])->prefix('wholesale/orders/{orderId}')->whereNumber('orderId')->group(function () {
    Route::get('payment-plan', [PaymentController::class, 'getPlan']);
    Route::post('payment-evidence', [PaymentController::class, 'submit'])->middleware('idempotent:required');
    Route::get('payment-evidence/{evidenceId}/receipt', [PaymentController::class, 'receipt'])->whereNumber('evidenceId');
});
