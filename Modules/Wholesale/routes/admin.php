<?php

use Illuminate\Support\Facades\Route;
use Modules\Wholesale\app\Http\Controllers\Admin\FulfilmentController;
use Modules\Wholesale\app\Http\Controllers\Admin\GrnController;
use Modules\Wholesale\app\Http\Controllers\Admin\PaymentController;
use Modules\Wholesale\app\Http\Controllers\Admin\SettingsController;
use Modules\Wholesale\app\Http\Controllers\Admin\TransporterController;

Route::group(['prefix' => 'admin/wholesale/fulfilment', 'as' => 'admin.wholesale.fulfilment.', 'middleware' => ['admin', 'actch:admin_panel', 'module:settings.system']], function () {
    Route::get('/', [FulfilmentController::class, 'index'])->name('index');

    Route::controller(TransporterController::class)->prefix('transporters')->as('transporters.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('save/{id?}', 'save')->whereNumber('id')->name('save');
        Route::post('{id}/toggle', 'toggle')->whereNumber('id')->name('toggle');
        Route::delete('{id}', 'delete')->whereNumber('id')->name('delete');
    });

    Route::controller(PaymentController::class)->prefix('payments')->as('payments.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::post('{id}/approve', 'approve')->whereNumber('id')->name('approve');
        Route::post('{id}/reject', 'reject')->whereNumber('id')->name('reject');
        Route::get('{id}/receipt', 'receipt')->whereNumber('id')->name('receipt');
    });

    Route::controller(GrnController::class)->prefix('grns')->as('grns.')->group(function () {
        Route::get('/', 'index')->name('index');
        Route::get('{id}', 'show')->whereNumber('id')->name('show');
        Route::post('{id}/verify', 'verify')->whereNumber('id')->name('verify');
        Route::post('{id}/resolve', 'resolve')->whereNumber('id')->name('resolve');
        Route::get('{id}/attachments/{attachmentId}', 'attachment')->whereNumber(['id', 'attachmentId'])->name('attachment');
    });

    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('settings', [SettingsController::class, 'save'])->name('settings.save');
});
