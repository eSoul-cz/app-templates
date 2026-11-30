<?php

declare(strict_types=1);

use App\Infrastructure\Http\Controllers\HomeController;
use Illuminate\Support\Facades\Route;

// `/` sends a guest to the login and a signed-in user to the dashboard.
Route::get('/', HomeController::class)->name('home');

Route::middleware('auth')->group(function (): void {
    Route::inertia('dashboard', 'Dashboard')->name('dashboard');
});

// The sign-in (laravel/auth-inertia): login, logout, password reset, and the password settings page.
require __DIR__ . '/auth.php';
require __DIR__ . '/settings.php';

// @esoul-slot routes
