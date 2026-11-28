<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp\Tools;

use App\Application\Contract\AiConnector\ToolCallAuditLog;
use App\Domain\AiConnector\ArgumentRedactor;
use App\Domain\AiConnector\ConnectorScope;
use App\Infrastructure\Models\Staff;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use LogicException;

/**
 * Base class of every tool of the AI connector on Lunar: ConnectorTool for the shop's staff (the tokens belong to
 * `Staff`, not to the customer `User`). The call itself (user, scope, audit) is ConnectorToolCall, shared with the core;
 * a tool declares its scope, implements execute() and asks the gates of the panel through authorizeFor().
 */
abstract class StaffConnectorTool extends Tool
{
    /** The scope the access token needs for this tool, e.g. ConnectorScope::ContentRead for a tool that only reads. */
    abstract protected function requiredScope(): ConnectorScope;

    abstract protected function execute(Request $request, Staff $user): Response|ResponseFactory;

    final public function handle(Request $request, ToolCallAuditLog $auditLog, ArgumentRedactor $redactor): Response|ResponseFactory
    {
        return ConnectorToolCall::run(
            $this->name(),
            $this->requiredScope(),
            $request,
            $auditLog,
            $redactor,
            Staff::class,
            fn (Authenticatable $user): Response|ResponseFactory => $this->execute($request, $user instanceof Staff ? $user : throw new LogicException('Unexpected user class.')),
        );
    }

    /** The same decision the panel makes for this action: a gate or permission; a refusal ends the call as "denied". */
    protected function authorizeFor(Staff $user, string $ability): void
    {
        Gate::forUser($user)->authorize($ability);
    }
}
