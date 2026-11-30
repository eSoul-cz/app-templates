<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Controllers\Auth;

use App\Infrastructure\Http\Controllers\Controller;
use App\Infrastructure\Models\User;
use Illuminate\Auth\Events\PasswordReset;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Password;
use Illuminate\Support\Str;
use Illuminate\Validation\Rules\Password as PasswordRule;
use Illuminate\Validation\ValidationException;
use Inertia\Inertia;
use Inertia\Response;

final class NewPasswordController extends Controller
{
    public function create(Request $request): Response
    {
        $email = $request->query('email');

        return Inertia::render('auth/ResetPassword', [
            // `?email[]=…` is no address: the form opens with an empty one and the reset then fails like any bad link.
            'email' => is_string($email) ? $email : '',
            'token' => $request->route('token'),
        ]);
    }

    /**
     * Sets the new password for a valid link. The new password ends every session of the account (the session
     * middleware compares password hashes), and the user signs in again: a reset link does not sign anybody in.
     *
     * @throws ValidationException
     */
    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'token' => ['required', 'string'],
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'confirmed', PasswordRule::defaults()],
        ]);

        $status = Password::reset(
            [
                'email' => $request->string('email')->trim()->lower()->toString(),
                'password' => $request->string('password')->toString(),
                'password_confirmation' => $request->string('password_confirmation')->toString(),
                'token' => $request->string('token')->toString(),
            ],
            function (User $user, string $password): void {
                $user->forceFill([
                    'password' => $password,
                    'remember_token' => Str::random(60),
                    // The user chose this password: it replaces one that somebody else set.
                    'must_change_password' => false,
                ])->save();

                event(new PasswordReset($user));
            },
        );

        if ($status === Password::PasswordReset) {
            return to_route('login')->with('status', __('sign-in.password_reset'));
        }

        // An unknown address, a wrong token and an expired token get one answer: the form must not tell who has an account.
        throw ValidationException::withMessages([
            'email' => __('sign-in.reset_invalid'),
        ]);
    }
}
