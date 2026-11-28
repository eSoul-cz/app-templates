<?php

declare(strict_types=1);

namespace App\Mcp;

use RuntimeException;

/** Thrown by `ConnectorTool::authorize()` (or the tool) when the signed-in person may not do this; it is audited as "denied". */
final class ToolDenied extends RuntimeException
{
}
