<?php

use App\Http\Controllers\Webhooks\PortalWebhookController;
use Illuminate\Support\Facades\Route;

Route::post('webhooks/portal/{secret}', PortalWebhookController::class)
    ->middleware('throttle:600,1')
    ->name('webhooks.portal');
