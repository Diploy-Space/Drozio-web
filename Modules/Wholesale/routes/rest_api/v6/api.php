<?php

use Illuminate\Support\Facades\Route;

Route::group(['prefix' => 'v6', 'middleware' => ['api_lang']], function () {
    require __DIR__.'/shared.php';
    require __DIR__.'/vendor.php';
    require __DIR__.'/customer.php';
});
