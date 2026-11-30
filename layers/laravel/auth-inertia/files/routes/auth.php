<?php

declare(strict_types=1);

use App\Infrastructure\Http\Controllers\Auth\AuthenticatedSessionController;
use App\Infrastructure\Http\Controllers\Auth\NewPasswordController;
use App\Infrastructure\Http\Controllers\Auth\PasswordResetLinkController;
use Illuminate\Support\Facades\Route;

// There is no registration route: accounts are created with `php artisan user:create`.
// Login and the reset link request are throttled in their form requests (per account and per address).

Route::middleware('guest')->group(function (): void {
    Route::get('login', [AuthenticatedSessionController::class, 'create'])
        ->name('login');

    Route::post('login', [AuthenticatedSessionController::class, 'store']);

    Route::get('forgot-password', [PasswordResetLinkController::class, 'create'])
        ->name('password.request');

    Route::post('forgot-password', [PasswordResetLinkController::class, 'store'])
        ->name('password.email');

    Route::get('reset-password/{token}', [NewPasswordController::class, 'create'])
        ->name('password.reset');

    Route::post('reset-password', [NewPasswordController::class, 'store'])
        ->middleware('throttle:6,1')
        ->name('password.store');
});

Route::middleware('auth')->group(function (): void {
    Route::post('logout', [AuthenticatedSessionController::class, 'destroy'])
        ->name('logout');
});
