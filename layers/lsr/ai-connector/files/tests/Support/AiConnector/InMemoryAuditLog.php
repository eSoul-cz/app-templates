<?php

declare(strict_types=1);

namespace Tests\Support\AiConnector;

use App\Services\AiConnector\ToolCallAuditLog;
use App\Services\AiConnector\ToolCallRecord;

final class InMemoryAuditLog implements ToolCallAuditLog
{
    /** @var list<ToolCallRecord> */
    public array $records = [];

    public function record(ToolCallRecord $record): void {
        $this->records[] = $record;
    }
}
