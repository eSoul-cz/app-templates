<?php

declare(strict_types=1);

namespace App\Infrastructure\Mcp\Tools\Lunar;

use App\Domain\Providers\LunarAiServiceProvider;
use App\Infrastructure\Mcp\Tools\StaffConnectorTool;
use App\Infrastructure\Models\Staff;
use Laravel\Mcp\Request;
use Laravel\Mcp\Response;

/** Shared parts of the catalogue tools: the two gates and the answer for an input the catalogue refuses. */
abstract class CatalogueTool extends StaffConnectorTool
{
    protected function authorizeView(Staff $user): void
    {
        $this->authorizeFor($user, LunarAiServiceProvider::VIEW_ABILITY);
    }

    protected function authorizeEdit(Staff $user): void
    {
        $this->authorizeFor($user, LunarAiServiceProvider::EDIT_ABILITY);
    }

    /** @param  list<string>  $allowed */
    protected function unknownArguments(Request $request, array $allowed): ?Response
    {
        $unknown = array_values(array_diff(array_keys($request->all()), $allowed));

        return $unknown === [] ? null : Response::error('Not accepted: ' . implode(', ', $unknown) . '. This tool accepts only: ' . implode(', ', $allowed) . '. An assistant cannot publish, approve, delete or change orders, customers or settings; a person does that in the admin.');
    }

    /** @param  list<string>  $problems */
    protected function refused(array $problems, string $what = 'The input is not valid, nothing was saved'): Response
    {
        return Response::error($what . ":\n- " . implode("\n- ", $problems));
    }
}
