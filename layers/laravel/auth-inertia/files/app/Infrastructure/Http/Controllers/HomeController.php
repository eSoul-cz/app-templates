<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers;

use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;

final class HomeController extends Controller
{
    /**
     * `/` has no page of its own: a guest goes to the login, a signed-in user to the dashboard.
     */
    public function __invoke(Request $request): RedirectResponse
    {
        return redirect()->route($request->user() === null ? 'login' : 'dashboard');
    }
}
