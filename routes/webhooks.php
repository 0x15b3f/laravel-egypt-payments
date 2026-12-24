<?php

use EgyptPayments\Http\Controllers\WebhookController;
use Illuminate\Support\Facades\Route;

Route::post(config('egypt-payments.webhooks.route').'/{gateway}', WebhookController::class)
    ->middleware((array) config('egypt-payments.webhooks.middleware', []))
    ->name('egypt-payments.webhook');
