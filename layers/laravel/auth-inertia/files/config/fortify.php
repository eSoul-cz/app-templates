<?php

declare(strict_types=1);

use Laravel\Fortify\Features;

return [

    /*
    | Fortify is headless: the pages are Inertia pages registered in App\Domain\Providers\FortifyServiceProvider.
    */
    'guard' => 'web',
    'passwords' => 'users',
    'username' => 'email',
    'email' => 'email',
    'lowercase_usernames' => true,

    /* Where a signed-in user lands when there is no intended URL. */
    'home' => '/account',

    'prefix' => '',
    'domain' => null,
    'middleware' => ['web'],

    /*
    | The login attempts are limited per e-mail and IP (Fortify's own limiter `login`: five a minute).
    */
    'limiters' => [
        'login' => 'login',
    ],

    'views' => true,

    /*
    | Registration is off unless AUTH_REGISTRATION_ENABLED=true: the route does not exist then. Evaluated at boot, so
    | a change needs `php artisan config:clear` and a restart.
    */
    'features' => array_values(array_filter([
        env('AUTH_REGISTRATION_ENABLED', false) ? Features::registration() : null,
        Features::resetPasswords(),
    ])),

];
