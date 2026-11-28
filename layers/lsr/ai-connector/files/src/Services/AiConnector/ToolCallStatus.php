<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

/** Result of one tool call in the audit log. */
enum ToolCallStatus: string
{
    case Succeeded = 'succeeded';
    /** Refused: a missing scope or a missing permission. */
    case Denied = 'denied';
    /** The tool ended with an error (an error result or an exception). */
    case Failed = 'failed';
}
