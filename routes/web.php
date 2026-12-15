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

// E-receipt of a paid order (signed link from the QR menu).
Route::get('/r/{order}', App\Http\Controllers\ReceiptController::class)
    ->whereUuid('order')
    ->middleware(['signed', 'throttle:qr-menu'])
    ->name('receipt');

// Printable tax documents (office users of the shop only).
Route::get('/print/tax-documents/{taxDocument}', App\Http\Controllers\PrintTaxDocumentController::class)
    ->whereNumber('taxDocument')
    ->name('tax-documents.print');

// Admin-Client "View as client": the banner's Stop viewing button.
Route::post('/view-as/stop', App\Http\Controllers\StopViewAsController::class)->name('view-as.stop');

// Admin-Client "Copy reset link": an owner without email sets a new password (signed, one use).
Route::get('/office/set-password/{user}', [App\Http\Controllers\OwnerSetPasswordController::class, 'show'])
    ->middleware('signed')->name('owner.set-password');
Route::post('/office/set-password/{user}', [App\Http\Controllers\OwnerSetPasswordController::class, 'store'])
    ->middleware(['signed', 'throttle:6,1'])->name('owner.set-password.store');
