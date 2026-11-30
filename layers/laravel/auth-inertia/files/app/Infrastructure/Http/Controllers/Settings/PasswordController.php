<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Settings;

use App\Infrastructure\Http\Controllers\Controller;
use App\Infrastructure\Models\User;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password;
use Inertia\Inertia;
use Inertia\Response;

final class PasswordController extends Controller
{
    public function edit(Request $request): Response
    {
        $user = $request->user();
        assert($user instanceof User);

        return Inertia::render('settings/Password', [
            'mustChangePassword' => $user->must_change_password,
            'status' => $request->session()->get('status'),
        ]);
    }

    /**
     * Changes the password of the signed-in user and ends every other session of the account.
     */
    public function update(Request $request): RedirectResponse
    {
        $request->validate([
            'current_password' => ['required', 'current_password'],
            'password' => ['required', Password::defaults(), 'confirmed', 'different:current_password'],
        ]);

        $user = $request->user();
        assert($user instanceof User);

        $wasForced = $user->must_change_password;

        $user->forceFill([
            'password' => $request->string('password')->toString(),
            'must_change_password' => false,
            // The remember-me cookies of the other devices stop working with the old token.
            'remember_token' => Str::random(60),
        ])->save();

        // The session middleware signs out every session whose password hash differs from the account's;
        // this call also renews the hash of this session and of its remember-me cookie, so this device stays signed in.
        Auth::logoutOtherDevices($request->string('password')->toString());

        return $wasForced
            ? redirect()->route('dashboard')
            : back()->with('status', __('sign-in.password_changed'));
    }
}
