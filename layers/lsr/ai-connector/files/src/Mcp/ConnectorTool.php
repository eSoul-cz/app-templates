<?php

declare(strict_types=1);

namespace App\Mcp;

use App\Services\AiConnector\ArgumentRedactor;
use App\Services\AiConnector\ConnectorScope;
use App\Services\AiConnector\ToolCallAuditLog;
use App\Services\AiConnector\ToolCallRecord;
use App\Services\AiConnector\ToolCallStatus;
use App\Services\Auth\User;
use App\Services\Auth\UserRepository;
use Mcp\Schema\Content\TextContent;
use Mcp\Schema\Result\CallToolResult;
use Mcp\Server\RequestContext;
use Psr\Clock\ClockInterface;
use Throwable;

/**
 * Base class of every MCP tool of the application. A tool extends it, declares `name()`, `description()` and the scope it
 * needs, and provides `__invoke(RequestContext $context, <its typed arguments>)`, which the MCP SDK calls and the tool
 * answers with `return $this->run($context, $arguments, fn (User $user): mixed => ...)`. `run()` then
 *
 *  1. takes the person from the access token (a tool acts as that person, never as the assistant),
 *  2. refuses a token without the required scope,
 *  3. calls `authorize()`, where the tool applies the same rule the application applies to that person for the same action,
 *  4. runs the action and records the call (with redacted arguments) in the audit log, whatever the outcome.
 *
 * A tool calls application services, not tables, and never does what the guidelines forbid (code, configuration, users or
 * permissions, permanent deletion, raw queries). Tools are discovered as DI services (`src/Mcp/Tools`).
 */
abstract class ConnectorTool
{
    public function __construct(
        private readonly UserRepository $users,
        private readonly ToolCallAuditLog $auditLog,
        private readonly ArgumentRedactor $redactor,
        private readonly ClockInterface $clock,
    ) {
    }

    /** The tool name the assistant sees (snake_case). */
    abstract public function name(): string;

    abstract public function description(): string;

    abstract protected function requiredScope(): ConnectorScope;

    /** Authorization hook: throw `ToolDenied` when this person may not do this. The default allows every signed-in person. */
    protected function authorize(User $user): void {
    }

    /**
     * @param array<string, mixed>   $arguments the tool arguments, for the audit log
     * @param callable(User): mixed  $action
     */
    final protected function run(RequestContext $context, array $arguments, callable $action): mixed {
        $startedAt = $this->clock->now();
        $started = hrtime(true);
        $token = $context->getAccessToken();
        $subject = $token?->getSubject();
        $user = $subject !== null && ctype_digit($subject) ? $this->users->findById((int) $subject) : null;
        $clientId = $token?->getClientId();
        $tokenId = $token?->getClaim('jti');
        $status = ToolCallStatus::Succeeded;
        $message = null;

        try {
            if ($token === null || $user === null) {
                $status = ToolCallStatus::Denied;
                $message = 'No authenticated user.';

                return $this->error('This connection is not signed in. Connect the assistant again.');
            }
            if ( ! $token->hasScope($this->requiredScope()->value)) {
                $status = ToolCallStatus::Denied;
                $message = 'Missing scope ' . $this->requiredScope()->value . '.';

                return $this->error('This connection was not granted the scope ' . $this->requiredScope()->value . '. Connect the assistant again and approve it.');
            }
            $this->authorize($user);

            return $action($user);
        } catch (ToolDenied $denied) {
            $status = ToolCallStatus::Denied;
            $message = $denied->getMessage();

            return $this->error('You are not allowed to do this in the application.');
        } catch (Throwable $exception) {
            $status = ToolCallStatus::Failed;
            $message = $exception::class;

            throw $exception;
        } finally {
            $this->auditLog->record(new ToolCallRecord(
                userId: $user?->id,
                clientId: $clientId,
                tokenId: is_string($tokenId) ? $tokenId : null,
                tool: $this->name(),
                arguments: $this->redactor->redact($arguments),
                status: $status,
                durationMs: (int) round((hrtime(true) - $started) / 1_000_000),
                calledAt: $startedAt,
                message: $message,
            ));
        }
    }

    private function error(string $message): CallToolResult {
        return CallToolResult::error([new TextContent($message)]);
    }
}
