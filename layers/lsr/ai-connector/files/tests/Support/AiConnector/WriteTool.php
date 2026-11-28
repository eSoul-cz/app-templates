<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Mcp\ConnectorTool;
use App\Mcp\ToolDenied;
use App\Services\AiConnector\ArgumentRedactor;
use App\Services\AiConnector\ConnectorScope;
use App\Services\Auth\User;
use Mcp\Server\RequestContext;
use RuntimeException;

/** A tool that needs content:write, to exercise the scope check, the authorization hook, the audit and the failure path. */
final class WriteTool extends ConnectorTool
{
    public static int $executions = 0;

    public function __construct(ConnectorFixture $fixture) {
        parent::__construct($fixture->users, $fixture->audit, new ArgumentRedactor(), $fixture->clock);
    }

    public function name(): string {
        return 'change_something';
    }

    public function description(): string {
        return 'A write tool for the tests.';
    }

    protected function requiredScope(): ConnectorScope {
        return ConnectorScope::ContentWrite;
    }

    public function __invoke(RequestContext $context, string $note, string $password = ''): mixed {
        return $this->run($context, ['note' => $note, 'password' => $password], static function (User $user) use ($note): string {
            if ($note === 'forbidden') {
                throw new ToolDenied('The person may not change this.');
            }
            if ($note === 'boom') {
                throw new RuntimeException('Something broke.');
            }
            self::$executions++;

            return 'changed by ' . $user->email;
        });
    }
}
