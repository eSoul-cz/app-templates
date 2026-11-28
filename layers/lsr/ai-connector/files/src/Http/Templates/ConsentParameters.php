<?php

declare(strict_types=1);

namespace App\Http\Templates;

use Lsr\Core\Controllers\TemplateParameters;

/** Props of the `oauth/Consent` Inertia page. */
final class ConsentParameters extends TemplateParameters
{
    use AutoFillParameters;

    public string $clientName = '';
    public string $appName = '';
    public string $userName = '';
    /** The query string of the authorization request, posted back with the decision. */
    public string $query = '';
    /** @var list<array{id: string, label: string}> */
    public array $scopes = [];
    /** @var array<string, string> */
    public array $text = [];
}
