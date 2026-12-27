<?php

use App\Http\Controllers\StorefrontController;
use Illuminate\Support\Facades\Route;

Route::view('/', 'home')->name('home');

Route::middleware('signed')->prefix('order')->name('storefront.')->group(function () {
    Route::get('confirmed/{order}', [StorefrontController::class, 'confirmation'])->name('confirmation');
    Route::get('{customer}', [StorefrontController::class, 'show'])->name('show');
    Route::post('{customer}', [StorefrontController::class, 'store'])->middleware('throttle:10,1')->name('store');
});
