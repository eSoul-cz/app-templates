<?php

declare(strict_types=1);

namespace App\Mcp\Tools;

use App\Mcp\ConnectorTool;
use App\Services\AiConnector\ConnectorScope;
use App\Services\Auth\User;
use Mcp\Server\RequestContext;

/** The one tool the layer ships: who the assistant is acting as. Domain tools of a project extend `ConnectorTool` the same way. */
final class WhoamiTool extends ConnectorTool
{
    public function name(): string {
        return 'whoami';
    }

    public function description(): string {
        return 'Returns the name and e-mail address of the person this assistant acts for. Use it to check the connection.';
    }

    protected function requiredScope(): ConnectorScope {
        return ConnectorScope::ContentRead;
    }

    /** @return array{id: int, name: string, email: string} */
    public function __invoke(RequestContext $context): mixed {
        return $this->run($context, [], static fn (User $user): array => ['id' => $user->id, 'name' => $user->name, 'email' => $user->email]);
    }
}
