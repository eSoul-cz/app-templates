<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp\Tools;

use App\Application\Contract\AiConnector\ToolCallAuditLog;
use App\Domain\AiConnector\ArgumentRedactor;
use App\Domain\AiConnector\ConnectorScope;
use App\Infrastructure\Models\User;
use Illuminate\Contracts\Auth\Authenticatable;
use Illuminate\Support\Facades\Gate;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Mcp\Server\Tool;
use LogicException;

/**
 * Base class of every tool of the AI connector (the convention, see the README, "AI connector").
 *
 * A tool declares the scope it needs and implements execute(); this class does the rest, in this order: the user
 * is taken from the access token, the scope is checked, execute() runs and the call is written to the audit log.
 * execute() calls an Application command or query with the user (never a model) and asks the same policies as
 * the admin through authorizeFor(), so the assistant never does more than its user may.
 */
abstract class ConnectorTool extends Tool
{
    /** The scope the access token needs for this tool, e.g. ConnectorScope::ContentRead for a tool that only reads. */
    abstract protected function requiredScope(): ConnectorScope;

    abstract protected function execute(Request $request, User $user): Response|ResponseFactory;

    final public function handle(Request $request, ToolCallAuditLog $auditLog, ArgumentRedactor $redactor): Response|ResponseFactory
    {
        return ConnectorToolCall::run(
            $this->name(),
            $this->requiredScope(),
            $request,
            $auditLog,
            $redactor,
            User::class,
            fn (Authenticatable $user): Response|ResponseFactory => $this->execute($request, $user instanceof User ? $user : throw new LogicException('Unexpected user class.')),
        );
    }

    /** The same decision the admin makes for this action: a policy or gate; a refusal ends the call as "denied". */
    protected function authorizeFor(User $user, string $ability, mixed $arguments = []): void
    {
        Gate::forUser($user)->authorize($ability, $arguments);
    }
}
