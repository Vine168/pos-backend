<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\KitchenController;
use App\Http\Controllers\Api\V1\OrderController;
use App\Http\Controllers\Api\V1\PaymentController;
use App\Http\Controllers\Api\V1\RefundController;
use App\Http\Controllers\Api\V1\ShiftController;
use App\Http\Controllers\Api\V1\StaffAuthController;
use App\Http\Controllers\Api\V1\StockController;
use App\Http\Controllers\Api\V1\SyncController;
use App\Http\Controllers\Api\V1\TableController;
use App\Http\Controllers\Api\V1\TaxDocumentController;
use Illuminate\Support\Facades\Route;

Route::pattern('order', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
Route::pattern('payment', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');
Route::pattern('shift', '[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}');

Route::get('health', HealthController::class)->name('health');

Route::post('devices/pair', [DeviceController::class, 'pair'])
    ->middleware('throttle:pairing')
    ->name('devices.pair');

// Device setup by an owner / manager signing in on the device (instead of a pairing code).
Route::post('devices/setup/sign-in', [DeviceController::class, 'setupSignIn'])
    ->middleware('throttle:pairing')
    ->name('devices.setup.sign-in');
Route::post('devices/setup', [DeviceController::class, 'setup'])
    ->middleware('throttle:pairing')
    ->name('devices.setup');

// Paired device (Authorization: Bearer <device token>)
Route::middleware(['auth:sanctum', 'device'])->group(function (): void {
    Route::get('bootstrap', BootstrapController::class)->name('bootstrap');
    Route::get('tables', [TableController::class, 'index'])->name('tables.index');
    Route::get('kitchen/tickets', [KitchenController::class, 'index'])->name('kitchen.tickets');
    Route::post('kitchen/items/status', [KitchenController::class, 'updateStatus'])->name('kitchen.items.status');
    Route::get('stock', [StockController::class, 'index'])->name('stock.index');

    Route::post('staff/pin-login', [StaffAuthController::class, 'pinLogin'])
        ->middleware('throttle:pin')
        ->name('staff.pin-login');

    // Acting as a signed-in staff member (X-Staff-Token)
    Route::middleware('staff')->group(function (): void {
        Route::post('staff/logout', [StaffAuthController::class, 'logout'])->name('staff.logout');

        Route::get('orders', [OrderController::class, 'index'])->name('orders.index');
        Route::post('orders', [OrderController::class, 'store'])->middleware('throttle:payments')->name('orders.store');
        Route::get('orders/{order}', [OrderController::class, 'show'])->name('orders.show');
        Route::post('orders/{order}/void', [OrderController::class, 'void'])->middleware('throttle:payments')->name('orders.void');
        Route::post('orders/{order}/move-items', [OrderController::class, 'moveItems'])->name('orders.move-items');
        Route::post('orders/{order}/payments', [PaymentController::class, 'store'])->middleware('throttle:payments')->name('orders.payments.store');
        Route::post('orders/{order}/refunds', [RefundController::class, 'store'])->middleware('throttle:payments')->name('orders.refunds.store');
        Route::get('orders/{order}/tax-documents', [TaxDocumentController::class, 'index'])->name('orders.tax-documents.index');
        Route::post('orders/{order}/tax-documents', [TaxDocumentController::class, 'store'])->middleware('throttle:payments')->name('orders.tax-documents.store');
        Route::get('payments/{payment}', [PaymentController::class, 'show'])->name('payments.show');
        Route::post('payments/{payment}/check', [PaymentController::class, 'check'])->middleware('throttle:payments')->name('payments.check');

        Route::get('shifts/current', [ShiftController::class, 'current'])->name('shifts.current');
        Route::post('shifts', [ShiftController::class, 'open'])->name('shifts.open');
        Route::post('shifts/{shift}/close', [ShiftController::class, 'close'])->name('shifts.close');
        Route::post('shifts/{shift}/cash-movements', [ShiftController::class, 'cashMovement'])->name('shifts.cash-movements.store');
        Route::post('drawer-open', [ShiftController::class, 'drawerOpen'])->name('drawer-open');

        Route::post('sync', SyncController::class)->middleware('throttle:payments')->name('sync');
    });
});
