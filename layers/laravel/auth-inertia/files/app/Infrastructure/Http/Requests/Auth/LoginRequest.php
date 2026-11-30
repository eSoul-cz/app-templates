<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Requests\Auth;

use Illuminate\Auth\Events\Lockout;
use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class LoginRequest extends FormRequest
{
    /** Failed attempts per e-mail address and client address within {@see self::CLIENT_DECAY_SECONDS}. */
    private const int CLIENT_MAX_ATTEMPTS = 5;

    private const int CLIENT_DECAY_SECONDS = 60;

    /** Failed attempts per account, from any address, within {@see self::ACCOUNT_DECAY_SECONDS}: it stops a guess spread over many addresses. */
    private const int ACCOUNT_MAX_ATTEMPTS = 20;

    private const int ACCOUNT_DECAY_SECONDS = 900;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, ValidationRule|array<mixed>|string>
     */
    public function rules(): array
    {
        return [
            'email' => ['required', 'string', 'email'],
            'password' => ['required', 'string'],
        ];
    }

    /**
     * Attempts to sign in with the credentials of the request.
     *
     * Both limits are checked before the credentials are, so a locked account refuses even the right password,
     * and the answer to a wrong password never says whether the account exists.
     *
     * @throws ValidationException
     */
    public function authenticate(): void
    {
        $this->ensureIsNotRateLimited();

        if ( ! Auth::attempt($this->only('email', 'password'), $this->boolean('remember'))) {
            RateLimiter::hit($this->clientThrottleKey(), self::CLIENT_DECAY_SECONDS);
            RateLimiter::hit($this->accountThrottleKey(), self::ACCOUNT_DECAY_SECONDS);

            throw ValidationException::withMessages([
                'email' => __('sign-in.failed'),
            ]);
        }

        RateLimiter::clear($this->clientThrottleKey());
        RateLimiter::clear($this->accountThrottleKey());
    }

    /**
     * @throws ValidationException
     */
    public function ensureIsNotRateLimited(): void
    {
        $key = match (true) {
            RateLimiter::tooManyAttempts($this->accountThrottleKey(), self::ACCOUNT_MAX_ATTEMPTS) => $this->accountThrottleKey(),
            RateLimiter::tooManyAttempts($this->clientThrottleKey(), self::CLIENT_MAX_ATTEMPTS) => $this->clientThrottleKey(),
            default => null,
        };

        if ($key === null) {
            return;
        }

        event(new Lockout($this));

        $seconds = RateLimiter::availableIn($key);

        throw ValidationException::withMessages([
            'email' => __('sign-in.throttle', [
                'seconds' => $seconds,
                'minutes' => (int) ceil($seconds / 60),
            ]),
        ]);
    }

    protected function prepareForValidation(): void
    {
        // Accounts are stored in lower case (`user:create`), and the throttle keys must not differ by case.
        $this->merge(['email' => $this->string('email')->trim()->lower()->toString()]);
    }

    private function clientThrottleKey(): string
    {
        return 'sign-in|' . $this->normalizedEmail() . '|' . $this->ip();
    }

    private function accountThrottleKey(): string
    {
        return 'sign-in-account|' . $this->normalizedEmail();
    }

    private function normalizedEmail(): string
    {
        return Str::transliterate(Str::lower((string) $this->string('email')));
    }
}
