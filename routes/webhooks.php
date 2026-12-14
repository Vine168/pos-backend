<?php

declare(strict_types=1);

use App\Http\Controllers\Webhooks\PaymentWebhookController;
use Illuminate\Support\Facades\Route;

/*
| Provider callbacks (no auth: each gateway verifies its own signature).
*/

Route::post('payments/{provider}', PaymentWebhookController::class)
    ->where('provider', '[a-z0-9_-]+')
    ->middleware('throttle:webhooks')
    ->name('payments');
