import type { Database } from '../Database.ts';
import { redact } from './Redactor.ts';

export type ToolCallStatus = 'ok' | 'denied' | 'invalid' | 'rate_limited' | 'error';

export interface ToolCall {
    readonly id: number;
    readonly at: number;
    readonly connectionId: number | null;
    readonly adminId: number | null;
    readonly clientName: string;
    readonly tool: string;
    readonly status: ToolCallStatus;
    readonly arguments: string;
    readonly message: string | null;
}

export interface ToolCallRecord {
    readonly connectionId: number;
    readonly adminId: number;
    readonly clientName: string;
    readonly tool: string;
    readonly status: ToolCallStatus;
    readonly arguments: unknown;
    readonly message?: string;
}

/** Writes one row per tool call. The arguments are redacted here, so no caller can forget it. */
export function recordToolCall(db: Database, call: ToolCallRecord, now = Date.now()): void {
    db.prepare(
        'INSERT INTO ai_tool_calls (connection_id, admin_id, client_name, tool, status, arguments, message, created_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
    ).run(
        call.connectionId,
        call.adminId,
        call.clientName,
        call.tool,
        call.status,
        JSON.stringify(redact(call.arguments ?? {})),
        call.message ?? null,
        now,
    );
}

export function listToolCalls(db: Database, limit = 50): ToolCall[] {
    const rows = db
        .prepare(
            'SELECT id, created_at, connection_id, admin_id, client_name, tool, status, arguments, message FROM ai_tool_calls ORDER BY created_at DESC, id DESC LIMIT ?',
        )
        .all(limit) as unknown as {
        id: number;
        created_at: number;
        connection_id: number | null;
        admin_id: number | null;
        client_name: string;
        tool: string;
        status: ToolCallStatus;
        arguments: string;
        message: string | null;
    }[];
    return rows.map((row) => ({
        id: row.id,
        at: row.created_at,
        connectionId: row.connection_id,
        adminId: row.admin_id,
        clientName: row.client_name,
        tool: row.tool,
        status: row.status,
        arguments: row.arguments,
        message: row.message,
    }));
}
