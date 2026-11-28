<?php

declare(strict_types=1);

use Illuminate\Support\Facades\Route;

Route::inertia('/', 'Welcome')->name('home');

// The sign-in itself (login, logout, password reset, registration) is Laravel Fortify's routes.
Route::inertia('/account', 'Account')->middleware('auth')->name('account');
