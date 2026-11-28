<?php

declare(strict_types=1);

namespace App\Services\AiConnector;

use App\Services\Db\Row;
use Lsr\Db\Connection;

final readonly class DibiToolCallAuditLog implements ToolCallAuditLog
{
    public function __construct(private Connection $db) {
    }

    public function record(ToolCallRecord $record): void {
        $this->db->query(
            'INSERT INTO ai_tool_calls %v',
            [
                'user_id'     => $record->userId,
                'client_id'   => $record->clientId,
                'token_id'    => $record->tokenId,
                'tool'        => $record->tool,
                'status'      => $record->status->value,
                'arguments'   => json_encode($record->arguments, JSON_THROW_ON_ERROR | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES),
                'message'     => $record->message === null ? null : mb_substr($record->message, 0, 500),
                'duration_ms' => $record->durationMs,
                'created_at'  => Row::format($record->calledAt),
            ],
        );
    }
}
