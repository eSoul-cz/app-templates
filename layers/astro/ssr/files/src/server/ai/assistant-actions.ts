import type { Database } from '../Database.ts';
import type { RedirectIssues } from '../redirect-input.ts';
import type { Admin } from '../Sessions.ts';
import type { Settings } from '../Settings.ts';
import { revokeConnection } from './OAuth.ts';
import { applyPendingChange, discardPendingChange } from './PendingChanges.ts';

/**
 * What the admin side of the AI connector does, apart from Astro: `src/actions/index.ts` passes the admin of the session
 * (or none) and turns a refusal into an `ActionError`. Both refusals are decided here, so a test can pin them.
 */
export interface AssistantContext {
    readonly db: Database;
    readonly settings: Settings;
    readonly admin: Admin | undefined;
}

/** No session (UNAUTHORIZED), or the connector is switched off (NOT_FOUND). */
export interface Refusal {
    readonly refused: 'UNAUTHORIZED' | 'NOT_FOUND';
}

/** What the page shows after applying a proposal of an assistant. */
export type ApplyOutcome =
    | { status: 'applied' }
    | { status: 'notFound' | 'targetGone' }
    | { status: 'invalid'; id: number; issues: RedirectIssues; pointedAt: readonly string[] };

/** The session first (as `requireAdmin` does in every action), then the switch. */
const gate = ({ settings, admin }: AssistantContext): Refusal | undefined => {
    if (!admin) return { refused: 'UNAUTHORIZED' };
    if (!settings.aiConnector.enabled) return { refused: 'NOT_FOUND' };
    return undefined;
};

export function revokeAssistant(context: AssistantContext, id: number): Refusal | { revoked: boolean } {
    return gate(context) ?? { revoked: revokeConnection(context.db, id) };
}

export function applyAssistantChange(context: AssistantContext, id: number): Refusal | ApplyOutcome {
    const refusal = gate(context);
    if (refusal) return refusal;
    const result = applyPendingChange(context.db, id, context.admin!.id);
    if (result.ok) return { status: 'applied' };
    if (result.reason === 'invalid') return { status: 'invalid', id, issues: result.issues, pointedAt: result.pointedAt };
    return { status: result.reason };
}

export function discardAssistantChange(context: AssistantContext, id: number): Refusal | { discarded: boolean } {
    const refusal = gate(context);
    if (refusal) return refusal;
    return { discarded: discardPendingChange(context.db, id, context.admin!.id) };
}
