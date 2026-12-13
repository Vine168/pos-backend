<?php

declare(strict_types=1);

use App\Http\Controllers\Api\V1\BootstrapController;
use App\Http\Controllers\Api\V1\DeviceController;
use App\Http\Controllers\Api\V1\HealthController;
use App\Http\Controllers\Api\V1\StaffAuthController;
use Illuminate\Support\Facades\Route;

Route::get('health', HealthController::class)->name('health');

Route::post('devices/pair', [DeviceController::class, 'pair'])
    ->middleware('throttle:pairing')
    ->name('devices.pair');

// Paired device (Authorization: Bearer <device token>)
Route::middleware(['auth:sanctum', 'device'])->group(function (): void {
    Route::get('bootstrap', BootstrapController::class)->name('bootstrap');

    Route::post('staff/pin-login', [StaffAuthController::class, 'pinLogin'])
        ->middleware('throttle:pin')
        ->name('staff.pin-login');

    // Acting as a signed-in staff member (X-Staff-Token)
    Route::middleware('staff')->group(function (): void {
        Route::post('staff/logout', [StaffAuthController::class, 'logout'])->name('staff.logout');
    });
});
