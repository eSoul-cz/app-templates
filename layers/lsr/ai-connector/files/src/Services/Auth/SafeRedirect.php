<?php

declare(strict_types=1);

namespace App\Services\Auth;

/** Accepts only an in-site path as a redirect target, so a sign-in link cannot send a person to another site. */
final class SafeRedirect
{
    public static function local(?string $target, string $default = '/'): string {
        if ($target === null || $target === '' || $target[0] !== '/') {
            return $default;
        }
        // "//host" and "/\host" are read by browsers as another origin; control characters split headers.
        if (str_starts_with($target, '//') || str_contains($target, '\\') || preg_match('/[\x00-\x1f\x7f]/', $target) === 1) {
            return $default;
        }

        return $target;
    }
}
