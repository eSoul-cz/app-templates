<?php

declare(strict_types=1);

/** @var Router $this */

use App\Http\Controllers\Auth\Login;
use App\Http\Controllers\Auth\Logout;
use Lsr\Core\Routing\Router;

// Sign-in. The POST routes are in the `csrf` group: only the app's own Inertia client may submit them.
$routes = $this->group('/')->middlewareAll('web');

$routes->get('login', [Login::class, 'show'])->name('login');
$routes->post('login', [Login::class, 'submit'])->middleware('csrf')->name('login.submit');
$routes->post('logout', [Logout::class, 'submit'])->middleware('csrf')->name('logout');
