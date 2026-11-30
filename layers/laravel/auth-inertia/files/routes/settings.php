<?php

declare(strict_types=1);

use App\Infrastructure\Http\Controllers\Settings\PasswordController;
use Illuminate\Support\Facades\Route;

Route::middleware('auth')->prefix('settings')->group(function (): void {
    Route::redirect('/', '/settings/password');

    Route::get('password', [PasswordController::class, 'edit'])
        ->name('password.edit');

    Route::put('password', [PasswordController::class, 'update'])
        ->name('password.update');
});
