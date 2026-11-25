<?php

use App\Http\Controllers\RestAPI\v6\Vendor\DrojioVerificationController;
use Illuminate\Support\Facades\Route;

Route::middleware('v6_seller_auth')->prefix('drojio/vendor/verification')->group(function () {
    Route::get('profile', [DrojioVerificationController::class, 'getProfile']);
    Route::put('profile', [DrojioVerificationController::class, 'updateProfile']);
    Route::post('documents', [DrojioVerificationController::class, 'uploadDocument'])->middleware('idempotent');
    Route::get('documents/{id}/file', [DrojioVerificationController::class, 'downloadDocument'])->whereNumber('id');
    Route::get('status', [DrojioVerificationController::class, 'getStatus']);
    Route::post('submit', [DrojioVerificationController::class, 'submit'])->middleware('idempotent');
    Route::post('resubmit', [DrojioVerificationController::class, 'resubmit'])->middleware('idempotent');
    Route::get('requirements', [DrojioVerificationController::class, 'getRequirements']);
    Route::post('verify-online', [DrojioVerificationController::class, 'verifyOnline'])->middleware('idempotent');
});
