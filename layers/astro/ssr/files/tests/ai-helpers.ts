/* eslint-disable @typescript-eslint/no-explicit-any -- the helpers read untyped JSON answers; the tests assert their shape */
import { createAdmin } from '../src/server/Auth.ts';
import type { Database } from '../src/server/Database.ts';
import { runMigrations } from '../src/server/Migrator.ts';
import { migrations } from '../src/server/migrations/index.ts';
import { handleRegister, handleToken, resourceUrl } from '../src/server/ai/http.ts';
import { handleMcp, type AiDeps } from '../src/server/ai/mcp.ts';
import { checkAuthorizeRequest, issueAuthorizationCode } from '../src/server/ai/OAuth.ts';
import { ToolRateLimit } from '../src/server/ai/RateLimit.ts';
import { pkceChallenge } from '../src/server/ai/tokens.ts';
import { parseSettings, type Settings } from '../src/server/Settings.ts';
import { cheapCost, memoryDatabase } from './helpers.ts';

export const redirectUri = 'https://claude.ai/api/mcp/auth_callback';
export const clientIp = '203.0.113.9';
export const verifier = 'a'.repeat(43);

export const settingsWith = (env: Record<string, string> = {}): Settings =>
    parseSettings({ SESSION_SECRET: 'x'.repeat(32), SITE_URL: 'https://app.example.com', AI_CONNECTOR_ENABLED: 'true', ...env });

export interface Fixture extends AiDeps {
    readonly adminId: number;
}

/** A migrated in-memory database with one admin and the connector switched on (or as `env` says). */
export async function fixture(env: Record<string, string> = {}): Promise<Fixture> {
    const db = memoryDatabase();
    runMigrations(db, migrations, () => undefined);
    const adminId = await createAdmin(db, 'admin@example.com', 'correct horse battery staple', cheapCost);
    const settings = settingsWith(env);
    return { db, settings, adminId, rateLimit: new ToolRateLimit(settings.aiConnector.rateLimitPerMinute), registerLimit: new ToolRateLimit(10) };
}

const post = (url: string, body: BodyInit, type: string) => new Request(url, { method: 'POST', headers: { 'Content-Type': type }, body });

export const registerRequest = (body: unknown) => post('https://app.example.com/oauth/register', JSON.stringify(body), 'application/json');
export const tokenRequest = (params: Record<string, string>) =>
    post('https://app.example.com/oauth/token', new URLSearchParams(params).toString(), 'application/x-www-form-urlencoded');

export async function registerAssistant(deps: AiDeps, name = 'Claude'): Promise<string> {
    const response = await handleRegister(
        registerRequest({ client_name: name, redirect_uris: [redirectUri], token_endpoint_auth_method: 'none' }),
        deps,
        clientIp,
    );
    return ((await response.json()) as { client_id: string }).client_id;
}

export const authorizeParams = (clientId: string, extra: Record<string, string> = {}) =>
    new URLSearchParams({
        client_id: clientId,
        redirect_uri: redirectUri,
        response_type: 'code',
        code_challenge: pkceChallenge(verifier),
        code_challenge_method: 'S256',
        state: 'xyz',
        ...extra,
    });

export interface Tokens {
    readonly access_token: string;
    readonly refresh_token: string;
    readonly scope: string;
}

/** The whole flow of an approval, without a browser: register, approve (as the admin), exchange the code. */
export async function connect(deps: Fixture, extra: Record<string, string> = {}, name = 'Claude'): Promise<Tokens & { clientId: string }> {
    const clientId = await registerAssistant(deps, name);
    const check = checkAuthorizeRequest(
        deps.db,
        resourceUrl(deps.settings),
        authorizeParams(clientId, { scope: 'content:read content:write', ...extra }),
    );
    if (!check.ok) throw new Error(`authorize check failed: ${JSON.stringify(check)}`);
    const code = issueAuthorizationCode(deps.db, check.request, deps.adminId);
    const response = await handleToken(
        tokenRequest({ grant_type: 'authorization_code', code, code_verifier: verifier, client_id: clientId, redirect_uri: redirectUri }),
        deps,
    );
    return { ...((await response.json()) as Tokens), clientId };
}

let rpcId = 0;

/** One JSON-RPC call to /mcp as the Streamable HTTP transport receives it. */
export const rpc = (deps: AiDeps, token: string | undefined, method: string, params: Record<string, unknown> = {}) =>
    handleMcp(
        new Request('https://app.example.com/mcp', {
            method: 'POST',
            headers: {
                'Content-Type': 'application/json',
                Accept: 'application/json, text/event-stream',
                ...(token ? { Authorization: `Bearer ${token}` } : {}),
            },
            body: JSON.stringify({ jsonrpc: '2.0', id: ++rpcId, method, params }),
        }),
        deps,
    );

export interface ToolAnswer {
    readonly isError: boolean;
    readonly data: Record<string, any>;
}

export async function callTool(deps: AiDeps, token: string, name: string, args: Record<string, unknown> = {}): Promise<ToolAnswer> {
    const response = await rpc(deps, token, 'tools/call', { name, arguments: args });
    const body = (await response.json()) as { result?: { isError?: boolean; structuredContent?: Record<string, any> }; error?: { message: string } };
    if (!body.result) throw new Error(`no result: ${JSON.stringify(body)}`);
    return { isError: body.result.isError === true, data: body.result.structuredContent ?? {} };
}

export const rows = (db: Database, sql: string) => db.prepare(sql).all() as Record<string, any>[];
