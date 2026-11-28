<?php

declare(strict_types=1);

namespace App\Http\Templates;

use Lsr\Core\Controllers\TemplateParameters;

/** Props of the `settings/Assistants` Inertia page. */
final class ConnectionsParameters extends TemplateParameters
{
    use AutoFillParameters;

    public string $userName = '';
    /** @var list<array{clientId: string, name: string, scopes: list<string>, connectedAt: string, lastUsedAt: ?string}> */
    public array $connections = [];
    /** @var array<string, string> */
    public array $text = [];
}
