<?php

use App\Http\Controllers\PublicMenuController;
use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::get('m/{shopCode}', [PublicMenuController::class, 'show'])->name('menu.show');
Route::get('m/{shopCode}/p/{product}', [PublicMenuController::class, 'showProduct'])->whereNumber('product')->name('menu.product');
Route::post('m/{shopCode}', [PublicMenuController::class, 'store'])->middleware('throttle:10,1')->name('menu.store');

Route::middleware('signed')->prefix('order')->name('storefront.')->group(function () {
    Route::get('confirmed/{order}', [StorefrontController::class, 'confirmation'])->name('confirmation');
    Route::get('{customer}', [StorefrontController::class, 'show'])->name('show');
    Route::post('{customer}', [StorefrontController::class, 'store'])->middleware('throttle:10,1')->name('store');
});
