<?php

declare(strict_types=1);

namespace App\Infrastructure\Http\Requests\Auth;

use Illuminate\Contracts\Validation\ValidationRule;
use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

final class PasswordResetLinkRequest extends FormRequest
{
    /** Requests per client address within a minute, whatever the e-mail address. */
    private const int CLIENT_MAX_ATTEMPTS = 5;

    private const int CLIENT_DECAY_SECONDS = 60;

    /** Requests per e-mail address within an hour, from any address: nobody can flood a mailbox. */
    private const int ACCOUNT_MAX_ATTEMPTS = 5;

    private const int ACCOUNT_DECAY_SECONDS = 3600;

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
        ];
    }

    /**
     * Counts the request against both limits. Every request counts, whether the account exists or not, so the
     * limit never says anything about the account.
     *
     * @throws ValidationException
     */
    public function hitRateLimiters(): void
    {
        $keys = [
            'password-link|' . $this->ip() => [self::CLIENT_MAX_ATTEMPTS, self::CLIENT_DECAY_SECONDS],
            'password-link-account|' . Str::transliterate(Str::lower((string) $this->string('email'))) => [self::ACCOUNT_MAX_ATTEMPTS, self::ACCOUNT_DECAY_SECONDS],
        ];

        foreach ($keys as $key => [$maxAttempts]) {
            if (RateLimiter::tooManyAttempts($key, $maxAttempts)) {
                throw ValidationException::withMessages([
                    'email' => __('sign-in.reset_link_throttle', ['seconds' => RateLimiter::availableIn($key)]),
                ]);
            }
        }

        foreach ($keys as $key => [, $decaySeconds]) {
            RateLimiter::hit($key, $decaySeconds);
        }
    }

    protected function prepareForValidation(): void
    {
        $email = $this->input('email');

        // A non-string value is left for the `string` rule to refuse.
        if (is_string($email)) {
            $this->merge(['email' => Str::lower(trim($email))]);
        }
    }
}
