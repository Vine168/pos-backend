<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::get('/', function () {
    return view('welcome');
});

// Public QR menu (qr_menu module): /m/{code} from a printed QR code.
Route::get('/m/{code}', App\Http\Controllers\QrMenuController::class)
    ->where('code', '[a-z0-9]{8,32}')
    ->middleware('throttle:qr-menu')
    ->name('qr-menu');
