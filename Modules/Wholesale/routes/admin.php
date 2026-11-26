<?php

use Illuminate\Support\Facades\Route;
use Modules\Wholesale\app\Http\Controllers\Admin\FulfilmentController;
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

    Route::get('settings', [SettingsController::class, 'index'])->name('settings.index');
    Route::post('settings', [SettingsController::class, 'save'])->name('settings.save');
});
