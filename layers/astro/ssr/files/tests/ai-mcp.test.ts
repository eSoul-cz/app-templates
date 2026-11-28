import { describe, expect, it } from 'vitest';
import { listRedirects, resolveRedirect, saveRedirect } from '../src/server/Redirects.ts';
import { listToolCalls } from '../src/server/ai/Audit.ts';
import { revokeConnection } from '../src/server/ai/OAuth.ts';
import { applyPendingChange, discardPendingChange, listPendingChanges } from '../src/server/ai/PendingChanges.ts';
import { redact, redacted } from '../src/server/ai/Redactor.ts';
import { ToolRateLimit } from '../src/server/ai/RateLimit.ts';
import { tools } from '../src/server/ai/tools.ts';
import { callTool, connect, fixture, rows, rpc } from './ai-helpers.ts';

const seedRedirect = (deps: Awaited<ReturnType<typeof fixture>>, from = '/old', to = '/new') => {
    const saved = saveRedirect(deps.db, undefined, { from, to, status: 301 });
    if (!saved.ok) throw new Error('seed failed');
    return saved.redirects.find((redirect) => redirect.from === from)!;
};

describe('/mcp access', () => {
    it('answers 401 with WWW-Authenticate that points at the metadata, without a token or with a bad one', async () => {
        const deps = await fixture();
        const none = await rpc(deps, undefined, 'tools/list');
        expect(none.status).toBe(401);
        expect(none.headers.get('www-authenticate')).toBe('Bearer resource_metadata="https://app.example.com/.well-known/oauth-protected-resource"');
        const bad = await rpc(deps, 'not-a-token', 'tools/list');
        expect(bad.status).toBe(401);
        expect(bad.headers.get('www-authenticate')).toContain('error="invalid_token"');
    });

    it('refuses a token that was revoked, and a method other than POST', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        expect((await rpc(deps, tokens.access_token, 'tools/list')).status).toBe(200);
        const get = await (
            await import('../src/server/ai/mcp.ts')
        ).handleMcp(new Request('https://app.example.com/mcp', { headers: { Authorization: `Bearer ${tokens.access_token}` } }), deps);
        expect(get.status).toBe(405);
        revokeConnection(deps.db, 1);
        expect((await rpc(deps, tokens.access_token, 'tools/list')).status).toBe(401);
    });

    it('lists exactly the tools of the connector, each with a scope and a schema', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        const body = (await (await rpc(deps, tokens.access_token, 'tools/list')).json()) as {
            result: { tools: { name: string; inputSchema: { type: string } }[] };
        };
        expect(body.result.tools.map((tool) => tool.name)).toEqual(['whoami', 'list_redirects', 'list_pending_changes', 'propose_redirect']);
        expect(body.result.tools.every((tool) => tool.inputSchema.type === 'object')).toBe(true);
    });

    it('has no tool that deletes, applies a change to the live site or touches settings, users or sessions', () => {
        const forbidden = /delete|remove|destroy|apply|approve|publish|deploy|setting|user|admin_|password|session|revoke|sql|query/i;
        expect(tools.filter((tool) => forbidden.test(tool.name)).map((tool) => tool.name)).toEqual([]);
        expect(tools.filter((tool) => tool.scope === 'content:read').every((tool) => tool.readOnly)).toBe(true);
        expect(tools.filter((tool) => !tool.readOnly).map((tool) => tool.name)).toEqual(['propose_redirect']);
    });

    it('answers an unknown tool with a protocol error', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        const body = (await (await rpc(deps, tokens.access_token, 'tools/call', { name: 'delete_redirect', arguments: { id: 1 } })).json()) as {
            error?: { message: string };
        };
        expect(body.error?.message).toContain('Unknown tool');
    });
});

describe('scopes', () => {
    it('refuses a write tool without content:write and a read tool without content:read, and audits the refusal', async () => {
        const deps = await fixture();
        const readOnly = await connect(deps, { scope: 'content:read' });
        const refused = await callTool(deps, readOnly.access_token, 'propose_redirect', { from: '/a', to: '/b', status: 301 });
        expect(refused).toMatchObject({ isError: true, data: { code: 'insufficient_scope', scope: 'content:write' } });
        expect(listPendingChanges(deps.db)).toEqual([]);
        expect(listToolCalls(deps.db)[0]).toMatchObject({ tool: 'propose_redirect', status: 'denied' });

        const writeOnly = await connect(deps, { scope: 'content:write' }, 'Writer');
        expect(await callTool(deps, writeOnly.access_token, 'list_redirects')).toMatchObject({ isError: true, data: { code: 'insufficient_scope' } });
    });
});

describe('whoami and the read tools', () => {
    it('says who the assistant acts as and with which scopes', async () => {
        const deps = await fixture();
        const tokens = await connect(deps, { scope: 'content:read' });
        expect(await callTool(deps, tokens.access_token, 'whoami')).toEqual({
            isError: false,
            data: { admin: 'admin@example.com', client: 'Claude', scopes: ['content:read'] },
        });
    });

    it('lists redirects with paging and flags the ones with a pending change', async () => {
        const deps = await fixture();
        const first = seedRedirect(deps, '/a', '/x');
        seedRedirect(deps, '/b', '/y');
        const tokens = await connect(deps);
        await callTool(deps, tokens.access_token, 'propose_redirect', { redirect_id: first.id, from: '/a', to: '/z', status: 301 });

        const all = await callTool(deps, tokens.access_token, 'list_redirects');
        expect(all.data.total).toBe(2);
        expect(all.data.redirects.map((r: { from: string; pending_change_id: number | null }) => [r.from, r.pending_change_id])).toEqual([
            ['/a', 1],
            ['/b', null],
        ]);
        const page = await callTool(deps, tokens.access_token, 'list_redirects', { limit: 1, offset: 1 });
        expect(page.data.redirects.map((r: { from: string }) => r.from)).toEqual(['/b']);
        expect((await callTool(deps, tokens.access_token, 'list_redirects', { limit: 0 })).data.code).toBe('invalid_input');
    });
});

describe('propose_redirect: the pending change', () => {
    it('stores a proposal and changes nothing on the live site until a person applies it', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        const answer = await callTool(deps, tokens.access_token, 'propose_redirect', { from: '/old-page', to: '/new-page', status: 301 });
        expect(answer.isError).toBe(false);
        expect(answer.data).toMatchObject({
            live: false,
            pending_change: { from: '/old-page', to: '/new-page', status: 301, proposed_by: 'Claude' },
        });

        // Not live: no row of `redirects`, no answer for the address.
        expect(listRedirects(deps.db)).toEqual([]);
        expect(resolveRedirect(deps.db, '/old-page')).toBeUndefined();
        expect(listPendingChanges(deps.db)).toHaveLength(1);

        // A person applies it in the admin (applyPendingChange is what the admin action calls); only then it is live.
        expect(applyPendingChange(deps.db, 1, deps.adminId)).toEqual({ ok: true });
        expect(resolveRedirect(deps.db, '/old-page')).toMatchObject({ status: 301, to: '/new-page' });
        expect(listPendingChanges(deps.db)).toEqual([]);
        expect(rows(deps.db, 'SELECT status, decided_by FROM ai_pending_changes')).toEqual([{ status: 'applied', decided_by: deps.adminId }]);
    });

    it('keeps the live row as it is for a change of an existing redirect, and lets a second proposal replace the first', async () => {
        const deps = await fixture();
        const live = seedRedirect(deps);
        const tokens = await connect(deps);
        await callTool(deps, tokens.access_token, 'propose_redirect', { redirect_id: live.id, from: '/old', to: '/first', status: 301 });
        const second = await callTool(deps, tokens.access_token, 'propose_redirect', { redirect_id: live.id, from: '/old', status: 410 });
        expect(second.data.replaced_earlier_proposal).toBe(true);
        expect(listPendingChanges(deps.db)).toHaveLength(1);
        expect(resolveRedirect(deps.db, '/old')).toMatchObject({ to: '/new' });
        expect(applyPendingChange(deps.db, 1, deps.adminId)).toEqual({ ok: true });
        expect(resolveRedirect(deps.db, '/old')).toMatchObject({ status: 410 });
    });

    it('discarding a proposal leaves the live site as it is', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        await callTool(deps, tokens.access_token, 'propose_redirect', { from: '/old', to: '/new', status: 301 });
        expect(discardPendingChange(deps.db, 1, deps.adminId)).toBe(true);
        expect(discardPendingChange(deps.db, 1, deps.adminId)).toBe(false);
        expect(listRedirects(deps.db)).toEqual([]);
        expect(listPendingChanges(deps.db)).toEqual([]);
    });

    it('refuses what the admin form refuses and stores nothing', async () => {
        const deps = await fixture();
        seedRedirect(deps, '/taken', '/somewhere');
        const tokens = await connect(deps);
        const propose = (input: Record<string, unknown>) => callTool(deps, tokens.access_token, 'propose_redirect', input);
        expect(await propose({ from: '/admin/x', to: '/y', status: 301 })).toMatchObject({
            isError: true,
            data: { code: 'invalid_redirect', issues: { from: 'reserved' } },
        });
        expect(await propose({ from: '/mcp', to: '/y', status: 301 })).toMatchObject({ isError: true, data: { issues: { from: 'reserved' } } });
        expect(await propose({ from: '/taken', to: '/y', status: 301 })).toMatchObject({ isError: true, data: { issues: { from: 'taken' } } });
        expect(await propose({ from: '/a', to: 'https://evil.example/', status: 301 })).toMatchObject({
            isError: true,
            data: { issues: { to: 'invalid' } },
        });
        expect(await propose({ from: '/a', to: '//evil.example', status: 301 })).toMatchObject({
            isError: true,
            data: { issues: { to: 'invalid' } },
        });
        expect(await propose({ from: '/a', status: 301 })).toMatchObject({ isError: true, data: { issues: { to: 'required' } } });
        expect(await propose({ from: '/a', to: '/a', status: 301 })).toMatchObject({ isError: true, data: { issues: { to: 'same' } } });
        expect(await propose({ redirect_id: 99, from: '/a', to: '/b', status: 301 })).toMatchObject({ isError: true, data: { code: 'not_found' } });
        expect(listPendingChanges(deps.db)).toEqual([]);
    });

    it('refuses invalid input before anything runs', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        for (const input of [
            {},
            { from: '/a', status: 302 },
            { from: '', status: 410 },
            { from: '/a', to: '/b', status: 301, extra: 1 },
            { from: 5, status: 410 },
        ]) {
            const answer = await callTool(deps, tokens.access_token, 'propose_redirect', input);
            expect(answer).toMatchObject({ isError: true, data: { code: 'invalid_input' } });
        }
        expect(listPendingChanges(deps.db)).toEqual([]);
        expect(listToolCalls(deps.db).every((call) => call.status === 'invalid')).toBe(true);
    });

    it('fails to apply a proposal that no longer passes the form rules, and keeps it pending', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        await callTool(deps, tokens.access_token, 'propose_redirect', { from: '/old', to: '/new', status: 301 });
        // Meanwhile a person made /old a redirect of its own.
        seedRedirect(deps, '/old', '/elsewhere');
        expect(applyPendingChange(deps.db, 1, deps.adminId)).toMatchObject({ ok: false, reason: 'invalid' });
        expect(listPendingChanges(deps.db)).toHaveLength(1);
        expect(resolveRedirect(deps.db, '/old')).toMatchObject({ to: '/elsewhere' });
    });

    it('lists the pending changes', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        await callTool(deps, tokens.access_token, 'propose_redirect', { from: '/old', status: 410 });
        const listed = await callTool(deps, tokens.access_token, 'list_pending_changes');
        expect(listed.data.pending_changes).toMatchObject([{ id: 1, redirect_id: null, from: '/old', to: null, status: 410 }]);
    });
});

describe('audit log and rate limit', () => {
    it('records every call with the user, the client, the tool and the outcome, and redacts the arguments', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        await callTool(deps, tokens.access_token, 'whoami');
        await callTool(deps, tokens.access_token, 'propose_redirect', {
            from: '/old',
            to: '/new',
            status: 301,
            password: 'hunter2',
            note: 'x'.repeat(500),
        });
        const calls = listToolCalls(deps.db);
        expect(calls.map((call) => [call.tool, call.status, call.clientName, call.adminId])).toEqual([
            ['propose_redirect', 'invalid', 'Claude', deps.adminId],
            ['whoami', 'ok', 'Claude', deps.adminId],
        ]);
        // The unknown fields are refused by the schema; the log still never keeps the secret or the long text whole.
        expect(calls[0]!.arguments).toContain(redacted);
        expect(calls[0]!.arguments).not.toContain('hunter2');
        expect(calls[0]!.arguments).toContain('truncated 300 characters');
    });

    it('redacts sensitive keys at any depth and cuts long strings', () => {
        expect(redact({ token: 'abc', nested: { Authorization: 'Bearer x', ok: 1 }, list: [{ api_key: 'k' }], text: 'y'.repeat(300) }, 50)).toEqual({
            token: redacted,
            nested: { Authorization: redacted, ok: 1 },
            list: [{ api_key: redacted }],
            text: `${'y'.repeat(50)}…[truncated 250 characters]`,
        });
    });

    it('rate limits per connection and records the refused call', async () => {
        const deps = { ...(await fixture({ AI_CONNECTOR_RATE_LIMIT: '2' })) };
        const limited = { ...deps, rateLimit: new ToolRateLimit(2) };
        const tokens = await connect(limited);
        expect((await callTool(limited, tokens.access_token, 'whoami')).isError).toBe(false);
        expect((await callTool(limited, tokens.access_token, 'whoami')).isError).toBe(false);
        const third = await callTool(limited, tokens.access_token, 'whoami');
        expect(third).toMatchObject({ isError: true, data: { code: 'rate_limited' } });
        expect(listToolCalls(limited.db)[0]).toMatchObject({ status: 'rate_limited' });
        // Another connection has its own budget.
        const other = await connect(limited, {}, 'ChatGPT');
        expect((await callTool(limited, other.access_token, 'whoami')).isError).toBe(false);
    });

    it('counts a call to an unknown tool against the rate limit and cuts its name in the audit log', async () => {
        const deps = await fixture();
        const limited = { ...deps, rateLimit: new ToolRateLimit(2) };
        const tokens = await connect(limited);
        const unknown = async (name: string) =>
            (await (await rpc(limited, tokens.access_token, 'tools/call', { name, arguments: {} })).json()) as {
                result?: { structuredContent?: { code: string } };
                error?: { message: string };
            };
        const longName = 'x'.repeat(5000);
        expect((await unknown(longName)).error).toBeDefined();
        expect((await unknown('nope')).error).toBeDefined();
        expect((await unknown('nope')).result?.structuredContent?.code).toBe('rate_limited');
        const calls = listToolCalls(limited.db);
        expect(calls[0]).toMatchObject({ status: 'rate_limited' });
        expect(Math.max(...calls.map((call) => call.tool.length))).toBe(100);
    });

    it('window of the limiter ends', () => {
        let now = 0;
        const limit = new ToolRateLimit(1, 1000, () => now);
        expect(limit.hit('a').allowed).toBe(true);
        expect(limit.hit('a')).toEqual({ allowed: false, retryAfterSeconds: 1 });
        now = 1001;
        expect(limit.hit('a').allowed).toBe(true);
    });
});
