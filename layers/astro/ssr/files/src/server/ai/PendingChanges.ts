import { transaction, type Database } from '../Database.ts';
import { listRedirects, saveRedirect, type SaveRedirectResult } from '../Redirects.ts';
import { checkRedirect, planSave, type RedirectInput, type RedirectIssues, type StoredRule } from '../redirect-input.ts';

/**
 * What an assistant proposes for the live site. A redirect is live the moment it is saved, so an assistant never saves
 * one: it stores a proposal here (checked by the same rules as the admin form), and a person applies it in the admin,
 * where `saveRedirect` runs again against the then current rows. Applying and discarding are admin actions only.
 */
export interface PendingChange {
    readonly id: number;
    readonly kind: 'redirect';
    /** The redirect this changes, or `null` for a new one. */
    readonly redirectId: number | null;
    readonly proposal: RedirectInput;
    readonly clientName: string;
    readonly createdAt: number;
    readonly updatedAt: number;
}

export type ProposeResult =
    | { readonly ok: true; readonly change: PendingChange; readonly replaced: boolean }
    | { readonly ok: false; readonly reason: 'notFound' }
    | { readonly ok: false; readonly reason: 'invalid'; readonly issues: RedirectIssues; readonly pointedAt: readonly string[] };

export interface Proposer {
    readonly connectionId: number;
    readonly adminId: number;
    readonly clientName: string;
}

interface Row {
    id: number;
    kind: string;
    redirect_id: number | null;
    payload: string;
    client_name: string;
    created_at: number;
    updated_at: number;
}

const toChange = (row: Row): PendingChange => ({
    id: row.id,
    kind: 'redirect',
    redirectId: row.redirect_id,
    proposal: JSON.parse(row.payload) as RedirectInput,
    clientName: row.client_name,
    createdAt: row.created_at,
    updatedAt: row.updated_at,
});

const columns = 'id, kind, redirect_id, payload, client_name, created_at, updated_at';

export const listPendingChanges = (db: Database): PendingChange[] =>
    (db.prepare(`SELECT ${columns} FROM ai_pending_changes WHERE status = 'pending' ORDER BY created_at, id`).all() as unknown as Row[]).map(
        toChange,
    );

/** The pending proposal that changes redirect `redirectId`, if any (the admin page shows it next to the live row). */
export const pendingFor = (changes: readonly PendingChange[], redirectId: number): PendingChange | undefined =>
    changes.find((change) => change.redirectId === redirectId);

const asRule = (rule: { id: number; from: string; to: string | null; status: 301 | 410 }): StoredRule => rule;

/**
 * Stores a proposal for a new redirect or for a change of redirect `redirectId`, checked with the rules of the admin form
 * against the live rows (`checkRedirect`, `planSave`). A second proposal for the same target replaces the first.
 * Writes nothing to `redirects`.
 */
export function proposeRedirect(db: Database, by: Proposer, redirectId: number | undefined, input: RedirectInput, now = Date.now()): ProposeResult {
    const checked = checkRedirect(input);
    if (checked.issues) return { ok: false, reason: 'invalid', issues: checked.issues, pointedAt: [] };
    const { value } = checked;
    const all = listRedirects(db).map(asRule);
    const before = redirectId === undefined ? undefined : all.find((rule) => rule.id === redirectId);
    if (redirectId !== undefined && !before) return { ok: false, reason: 'notFound' };
    const plan = planSave(
        value,
        all.filter((rule) => rule.id !== redirectId),
        before?.from,
    );
    if (plan.issues) return { ok: false, reason: 'invalid', issues: plan.issues, pointedAt: (plan.pointedAt ?? []).map((rule) => rule.from) };

    const payload = JSON.stringify({ from: value.from, to: value.to ?? '', status: value.status } satisfies RedirectInput);
    const targetKey = redirectId === undefined ? `from:${value.from}` : `id:${redirectId}`;
    return transaction(db, (): ProposeResult => {
        const existing = db
            .prepare("SELECT id FROM ai_pending_changes WHERE kind = 'redirect' AND target_key = ? AND status = 'pending'")
            .get(targetKey) as { id: number } | undefined;
        let id: number;
        if (existing) {
            db.prepare(
                'UPDATE ai_pending_changes SET payload = ?, connection_id = ?, admin_id = ?, client_name = ?, updated_at = ? WHERE id = ?',
            ).run(payload, by.connectionId, by.adminId, by.clientName, now, existing.id);
            id = existing.id;
        } else {
            id = Number(
                db
                    .prepare(
                        `INSERT INTO ai_pending_changes (kind, target_key, redirect_id, payload, status, connection_id, admin_id, client_name, created_at, updated_at)
                         VALUES ('redirect', ?, ?, ?, 'pending', ?, ?, ?, ?, ?)`,
                    )
                    .run(targetKey, redirectId ?? null, payload, by.connectionId, by.adminId, by.clientName, now, now).lastInsertRowid,
            );
        }
        const row = db.prepare(`SELECT ${columns} FROM ai_pending_changes WHERE id = ?`).get(id) as unknown as Row;
        return { ok: true, change: toChange(row), replaced: existing !== undefined };
    });
}

export type DecisionResult =
    | { readonly ok: true }
    | { readonly ok: false; readonly reason: 'notFound' | 'targetGone' }
    // The live rows changed since the proposal and it no longer passes the checks of the admin form; it stays pending.
    | { readonly ok: false; readonly reason: 'invalid'; readonly issues: RedirectIssues; readonly pointedAt: readonly string[] };

/** A person applies a proposal: it is saved like the admin form saves it (`saveRedirect`), then marked applied. */
export function applyPendingChange(db: Database, id: number, adminId: number, now = Date.now()): DecisionResult {
    return transaction(db, (): DecisionResult => {
        const row = db.prepare(`SELECT ${columns} FROM ai_pending_changes WHERE id = ? AND status = 'pending'`).get(id) as unknown as Row | undefined;
        if (!row) return { ok: false, reason: 'notFound' };
        const change = toChange(row);
        // `saveRedirect` joins this transaction.
        const saved: SaveRedirectResult = saveRedirect(db, change.redirectId ?? undefined, change.proposal, now);
        if (!saved.ok) {
            return saved.reason === 'notFound'
                ? { ok: false, reason: 'targetGone' }
                : { ok: false, reason: 'invalid', issues: saved.issues, pointedAt: saved.pointedAt };
        }
        db.prepare("UPDATE ai_pending_changes SET status = 'applied', decided_at = ?, decided_by = ? WHERE id = ?").run(now, adminId, id);
        return { ok: true };
    });
}

/** A person turns a proposal down; the live site stays as it is. */
export function discardPendingChange(db: Database, id: number, adminId: number, now = Date.now()): boolean {
    const result = db
        .prepare("UPDATE ai_pending_changes SET status = 'discarded', decided_at = ?, decided_by = ? WHERE id = ? AND status = 'pending'")
        .run(now, adminId, id);
    return Number(result.changes) > 0;
}
