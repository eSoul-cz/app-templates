<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Auth;

use App\Infrastructure\Http\Controllers\Controller;
use App\Infrastructure\Http\Requests\Auth\PasswordResetLinkRequest;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Inertia\Inertia;
use Inertia\Response;

final class PasswordResetLinkController extends Controller
{
    public function create(Request $request): Response
    {
        return Inertia::render('auth/ForgotPassword', [
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * The answer is the same for an address with an account, without one and for a link that was throttled by the
     * broker (one per account and minute), so the form cannot be used to find out who has an account.
     */
    public function store(PasswordResetLinkRequest $request): RedirectResponse
    {
        $request->hitRateLimiters();

        Password::sendResetLink($request->only('email'));

        return back()->with('status', __('sign-in.reset_link_sent'));
    }
}
