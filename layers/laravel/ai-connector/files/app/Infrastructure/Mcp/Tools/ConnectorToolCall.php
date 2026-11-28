<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp\Tools;

use App\Application\Contract\AiConnector\ToolCallAuditLog;
use App\Application\Dto\AiConnector\ToolCallRecord;
use App\Domain\AiConnector\ArgumentRedactor;
use App\Domain\AiConnector\ConnectorScope;
use App\Domain\AiConnector\ToolCallStatus;
use Closure;
use DateTimeImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Contracts\Auth\Authenticatable;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;
use Laravel\Mcp\ResponseFactory;
use Laravel\Passport\AccessToken;
use Throwable;

/**
 * One tool call, in this order: the user is taken from the access token, the scope is checked, the tool runs and the
 * call is written to the audit log (also a refused or failed one). It serves every base class of a tool
 * (ConnectorTool for the application's `User`, and the base class of a panel whose staff is another model), so the
 * rule is in one place; `$principal` is the model class the tokens of the panel belong to.
 */
final class ConnectorToolCall
{
    /**
     * @param  class-string<Authenticatable>  $principal
     * @param  Closure(Authenticatable): (Response|ResponseFactory)  $execute
     */
    public static function run(
        string $tool,
        ConnectorScope $scope,
        Request $request,
        ToolCallAuditLog $auditLog,
        ArgumentRedactor $redactor,
        string $principal,
        Closure $execute,
    ): Response|ResponseFactory {
        $startedAt = new DateTimeImmutable();
        $startedMicro = microtime(true);
        $user = $request->user('api');
        $token = $user !== null && method_exists($user, 'currentAccessToken') ? $user->currentAccessToken() : null;
        $status = ToolCallStatus::Succeeded;
        $detail = null;

        try {
            if ( ! $user instanceof $principal || $token === null) {
                $status = ToolCallStatus::Denied;
                $detail = 'No authenticated user.';

                return Response::error('This connection is not signed in. Connect the assistant again.');
            }

            if ( ! $token->can($scope->value)) {
                $status = ToolCallStatus::Denied;
                $detail = "Missing scope {$scope->value}.";

                return Response::error("This connection was not granted the scope {$scope->value}. Connect the assistant again and approve it.");
            }

            $response = $execute($user);

            if (self::isError($response)) {
                $status = ToolCallStatus::Failed;
            }

            return $response;
        } catch (AuthorizationException $exception) {
            $status = ToolCallStatus::Denied;
            $detail = $exception->getMessage();

            return Response::error('You are not allowed to do this in the application.');
        } catch (Throwable $exception) {
            $status = ToolCallStatus::Failed;
            $detail = $exception::class;

            throw $exception;
        } finally {
            $auditLog->record(new ToolCallRecord(
                userId: $user instanceof $principal && is_numeric($user->getAuthIdentifier()) ? (int) $user->getAuthIdentifier() : null,
                clientId: $token instanceof AccessToken ? (string) $token->oauth_client_id : null,
                tool: $tool,
                arguments: $redactor->redact($request->all()),
                status: $status,
                durationMs: (int) round((microtime(true) - $startedMicro) * 1000),
                calledAt: $startedAt,
                detail: $detail,
            ));
        }
    }

    private static function isError(Response|ResponseFactory $response): bool
    {
        $responses = $response instanceof ResponseFactory ? $response->responses() : collect([$response]);

        return $responses->contains(static fn (Response $item): bool => $item->isError());
    }
}
