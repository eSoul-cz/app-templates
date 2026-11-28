import { z } from 'astro/zod';
import type { Database } from '../Database.ts';
import { listRedirects } from '../Redirects.ts';
import { redirectLimits } from '../redirect-input.ts';
import { listPendingChanges, pendingFor, proposeRedirect, type PendingChange } from './PendingChanges.ts';
import type { Principal } from './OAuth.ts';
import type { Scope } from './scopes.ts';

/**
 * The tools of the connector: what an assistant may do in this application. Each one declares the scope it needs, takes
 * validated input and acts as the admin who connected it, through the same server functions the admin uses
 * (`Redirects.ts`, `redirect-input.ts`); an unknown field is refused, not ignored. The list is the whole surface: there is no tool that applies a change to the
 * live site, deletes, or touches settings, accounts or sessions, and a test pins that.
 */
export interface ToolContext {
    readonly db: Database;
    readonly principal: Principal;
}

export type ToolResult =
    | { readonly ok: true; readonly data: Record<string, unknown> }
    | { readonly ok: false; readonly code: string; readonly message: string; readonly details?: Record<string, unknown> };

export interface Tool {
    readonly name: string;
    readonly title: string;
    readonly description: string;
    readonly scope: Scope;
    readonly readOnly: boolean;
    readonly input: z.ZodObject;
    run(context: ToolContext, input: Record<string, unknown>): ToolResult;
}

const defineTool = <S extends z.ZodObject>(
    tool: Omit<Tool, 'input' | 'run'> & { input: S; run(context: ToolContext, input: z.infer<S>): ToolResult },
): Tool => tool as unknown as Tool;

const iso = (at: number) => new Date(at).toISOString();

const describeChange = (change: PendingChange) => ({
    id: change.id,
    redirect_id: change.redirectId,
    from: change.proposal.from,
    to: change.proposal.status === 301 ? change.proposal.to : null,
    status: change.proposal.status,
    proposed_by: change.clientName,
    proposed_at: iso(change.updatedAt),
});

const whoami = defineTool({
    name: 'whoami',
    title: 'Who am I',
    description: 'Returns the admin account this assistant acts as and the scopes this connection was granted.',
    scope: 'content:read',
    readOnly: true,
    input: z.strictObject({}),
    run: ({ principal }) => ({ ok: true, data: { admin: principal.adminEmail, client: principal.clientName, scopes: principal.scopes } }),
});

const listRedirectsTool = defineTool({
    name: 'list_redirects',
    title: 'List redirects',
    description:
        'Lists the redirects of old addresses that the site serves now (id, old address, answer 301 or 410, new address, hits), sorted by old address. ' +
        'A redirect with a pending_change_id has a change proposed by an assistant that a person has not applied yet.',
    scope: 'content:read',
    readOnly: true,
    input: z.strictObject({
        limit: z.number().int().min(1).max(200).default(100).describe('How many redirects to return.'),
        offset: z.number().int().min(0).default(0).describe('How many redirects to skip.'),
    }),
    run: ({ db }, { limit, offset }) => {
        const all = listRedirects(db);
        const pending = listPendingChanges(db);
        return {
            ok: true,
            data: {
                total: all.length,
                redirects: all.slice(offset, offset + limit).map((redirect) => ({
                    id: redirect.id,
                    from: redirect.from,
                    to: redirect.to,
                    status: redirect.status,
                    hits: redirect.hits,
                    pending_change_id: pendingFor(pending, redirect.id)?.id ?? null,
                })),
            },
        };
    },
});

const listPending = defineTool({
    name: 'list_pending_changes',
    title: 'List pending changes',
    description: 'Lists the changes that assistants proposed and that a person has not applied or discarded in the admin yet. None of them is live.',
    scope: 'content:read',
    readOnly: true,
    input: z.strictObject({}),
    run: ({ db }) => ({ ok: true, data: { pending_changes: listPendingChanges(db).map(describeChange) } }),
});

const proposeRedirectTool = defineTool({
    name: 'propose_redirect',
    title: 'Propose a redirect',
    description:
        'Proposes a new redirect of an old address (301 to a new address of this site, or 410 gone) or, with redirect_id, a change of an existing one. ' +
        'The proposal is checked by the rules of the admin form and stored as a PENDING CHANGE: the live site does not change until a person applies it in the admin ' +
        'under "Připojení asistenti". A second proposal for the same redirect replaces the first. Deleting a redirect is not possible.',
    scope: 'content:write',
    readOnly: false,
    input: z.strictObject({
        redirect_id: z
            .number()
            .int()
            .positive()
            .optional()
            .describe('The id of the redirect to change (from list_redirects). Omit it for a new redirect.'),
        from: z
            .string()
            .min(1)
            .max(redirectLimits.path)
            .describe('The old address, a path such as /old-page; a trailing * makes a prefix rule such as /old/*.'),
        to: z
            .string()
            .max(redirectLimits.path)
            .optional()
            .describe('The new address, a path of this site starting with /. Required for 301, ignored for 410.'),
        status: z.union([z.literal(301), z.literal(410)]).describe('301: moved to `to`. 410: gone for good.'),
    }),
    run: ({ db, principal }, { redirect_id, from, to, status }) => {
        const result = proposeRedirect(
            db,
            { connectionId: principal.connectionId, adminId: principal.adminId, clientName: principal.clientName },
            redirect_id,
            { from, to: to ?? '', status },
        );
        if (result.ok) {
            return {
                ok: true,
                data: {
                    pending_change: describeChange(result.change),
                    replaced_earlier_proposal: result.replaced,
                    live: false,
                    message: 'Stored as a pending change. The live site is unchanged until a person applies it in the admin.',
                },
            };
        }
        if (result.reason === 'notFound') return { ok: false, code: 'not_found', message: 'There is no redirect with this redirect_id.' };
        return {
            ok: false,
            code: 'invalid_redirect',
            message: 'The redirect is refused by the rules of the admin form; nothing was stored.',
            details: { issues: result.issues, conflicting_redirects: result.pointedAt },
        };
    },
});

/** Every tool of the connector. A new tool is added here and gets the tests listed in the README. */
export const tools: readonly Tool[] = [whoami, listRedirectsTool, listPending, proposeRedirectTool];
