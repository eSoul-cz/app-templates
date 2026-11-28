<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

interface ToolCallAuditLog
{
    public function record(ToolCallRecord $record): void;
}
