<?php

use Illuminate\Support\Facades\Route;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Shared\GrnViewController;
use Modules\Wholesale\app\Http\Controllers\RestAPI\v6\Shared\ShipmentController;

Route::middleware('feature:wholesale_fulfilment')->prefix('wholesale/orders/{orderId}')->whereNumber('orderId')->group(function () {
    Route::get('shipment', [ShipmentController::class, 'show']);
});

Route::middleware('feature:wholesale_grn')->prefix('wholesale')->group(function () {
    Route::get('orders/{orderId}/grns', [GrnViewController::class, 'getList'])->whereNumber('orderId');
    Route::get('grns/{grnId}', [GrnViewController::class, 'show'])->whereNumber('grnId');
    Route::get('grns/{grnId}/attachments/{attachmentId}', [GrnViewController::class, 'attachment'])->whereNumber(['grnId', 'attachmentId']);
});
