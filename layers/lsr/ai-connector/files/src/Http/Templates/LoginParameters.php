<?php

declare(strict_types=1);

namespace App\Http\Templates;

use Lsr\Core\Controllers\TemplateParameters;

/** Props of the `Login` Inertia page. */
final class LoginParameters extends TemplateParameters
{
    use AutoFillParameters;

    public string $next = '/';
    /** One of `invalid`, `throttled` or empty. */
    public string $error = '';
    /** @var array<string, string> */
    public array $text = [];
}
