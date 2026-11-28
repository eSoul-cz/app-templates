import { describe, expect, it } from 'vitest';
import { resetAdminPassword } from '../src/server/Auth.ts';
import { cheapCost } from './helpers.ts';
import { handleRegister, handleToken, authorizationServerMetadata, protectedResourceMetadata } from '../src/server/ai/http.ts';
import { handleMcp } from '../src/server/ai/mcp.ts';
import {
    authenticate,
    checkAuthorizeRequest,
    registerClient,
    issueAuthorizationCode,
    listConnections,
    revokeConnection,
} from '../src/server/ai/OAuth.ts';
import { decideAuthorization, pickLanguage, readConsentPost, safeLoginNext } from '../src/server/ai/consent.ts';
import { pkceChallenge } from '../src/server/ai/tokens.ts';
import { parseSettings } from '../src/server/Settings.ts';
import {
    authorizeParams,
    clientIp,
    connect,
    fixture,
    settingsWith,
    redirectUri,
    registerAssistant,
    registerRequest,
    rows,
    tokenRequest,
    verifier,
} from './ai-helpers.ts';

const get = (path: string, init?: RequestInit) => new Request(`https://app.example.com${path}`, init);
const resource = 'https://app.example.com/mcp';

describe('the switch', () => {
    it('is off by default and reads AI_CONNECTOR_ENABLED', () => {
        expect(parseSettings({ SESSION_SECRET: 'x'.repeat(32) }).aiConnector.enabled).toBe(false);
        expect(parseSettings({ SESSION_SECRET: 'x'.repeat(32), AI_CONNECTOR_ENABLED: 'true' }).aiConnector.enabled).toBe(true);
        expect(() => parseSettings({ SESSION_SECRET: 'x'.repeat(32), AI_CONNECTOR_ENABLED: 'yes' })).toThrow(/AI_CONNECTOR_ENABLED/);
    });

    it('answers 404 on every endpoint while it is off', async () => {
        const deps = await fixture({ AI_CONNECTOR_ENABLED: 'false' });
        const answers = await Promise.all([
            handleMcp(get('/mcp', { method: 'POST' }), deps),
            protectedResourceMetadata(get('/.well-known/oauth-protected-resource'), deps),
            authorizationServerMetadata(get('/.well-known/oauth-authorization-server'), deps),
            handleRegister(registerRequest({ redirect_uris: [redirectUri] }), deps, clientIp),
            handleToken(tokenRequest({ grant_type: 'refresh_token', refresh_token: 'x' }), deps),
        ]);
        expect(answers.map((response) => response.status)).toEqual([404, 404, 404, 404, 404]);
    });

    it('lists the default redirect domains and takes a custom list', () => {
        const defaults = parseSettings({ SESSION_SECRET: 'x'.repeat(32) }).aiConnector.redirectDomains;
        expect(defaults).toEqual(['claude.ai', 'claude.com', 'chatgpt.com', 'chat.openai.com', 'platform.openai.com']);
        const custom = parseSettings({ SESSION_SECRET: 'x'.repeat(32), AI_CONNECTOR_REDIRECT_DOMAINS: ' Example.org , https://other.test/ ' });
        expect(custom.aiConnector.redirectDomains).toEqual(['example.org', 'other.test']);
    });
});

describe('discovery', () => {
    it('publishes the protected-resource and authorization-server metadata (RFC 9728, RFC 8414)', async () => {
        const deps = await fixture();
        const resourceDoc = await protectedResourceMetadata(get('/.well-known/oauth-protected-resource'), deps).json();
        expect(resourceDoc).toMatchObject({
            resource,
            authorization_servers: ['https://app.example.com'],
            scopes_supported: ['content:read', 'content:write'],
            bearer_methods_supported: ['header'],
        });
        const server = await authorizationServerMetadata(get('/.well-known/oauth-authorization-server'), deps).json();
        expect(server).toMatchObject({
            issuer: 'https://app.example.com',
            authorization_endpoint: 'https://app.example.com/oauth/authorize',
            token_endpoint: 'https://app.example.com/oauth/token',
            registration_endpoint: 'https://app.example.com/oauth/register',
            code_challenge_methods_supported: ['S256'],
            grant_types_supported: ['authorization_code', 'refresh_token'],
            token_endpoint_auth_methods_supported: ['none'],
        });
    });
});

describe('dynamic client registration', () => {
    it('registers a public client whose redirect address is on the allowlist', async () => {
        const deps = await fixture();
        const response = await handleRegister(registerRequest({ client_name: 'Claude', redirect_uris: [redirectUri] }), deps, clientIp);
        expect(response.status).toBe(201);
        expect(await response.json()).toMatchObject({
            client_name: 'Claude',
            redirect_uris: [redirectUri],
            token_endpoint_auth_method: 'none',
            scope: 'content:read content:write',
        });
    });

    it.each([
        ['another domain', ['https://evil.example/callback']],
        ['a subdomain of an allowed one', ['https://evil.claude.ai/callback']],
        ['http', ['http://claude.ai/callback']],
        ['credentials in the address', ['https://user@claude.ai/callback']],
        ['a fragment', ['https://claude.ai/callback#x']],
        ['one bad address among good ones', [redirectUri, 'https://evil.example/callback']],
        ['no address', []],
    ])('refuses %s', async (_label, uris) => {
        const deps = await fixture();
        const response = await handleRegister(registerRequest({ redirect_uris: uris }), deps, clientIp);
        expect(response.status).toBe(400);
        expect(await response.json()).toMatchObject({ error: 'invalid_redirect_uri' });
        expect(rows(deps.db, 'SELECT * FROM oauth_clients')).toEqual([]);
    });

    it('makes room for a new client by evicting the oldest one without a connection or a live code', async () => {
        const deps = await fixture();
        const now = Date.now();
        const body = { client_name: 'Flood', redirect_uris: [redirectUri] };
        const ids: string[] = [];
        for (let i = 0; i < 500; i++) {
            const result = registerClient(deps.db, deps.settings.aiConnector, body, now + i);
            if (!result.ok) throw new Error('setup failed');
            ids.push(result.client.id);
        }
        // The oldest client is connected, the second has a live code: both stay; the third is the oldest that may go.
        deps.db
            .prepare(
                'INSERT INTO ai_connections (client_id, admin_id, scope, access_expires_at, refresh_expires_at, created_at) VALUES (?, ?, ?, 0, 0, 0)',
            )
            .run(ids[0]!, deps.adminId, 'content:read');
        deps.db
            .prepare(
                "INSERT INTO oauth_codes (code_hash, client_id, admin_id, redirect_uri, scope, code_challenge, expires_at) VALUES ('h', ?, ?, 'u', 's', 'c', ?)",
            )
            .run(ids[1]!, deps.adminId, now + 60_000);
        const added = registerClient(deps.db, deps.settings.aiConnector, body, now + 1000);
        expect(added.ok).toBe(true);
        const left = rows(deps.db, 'SELECT id FROM oauth_clients').map((row) => row.id);
        expect(left).toHaveLength(500);
        expect(left).toContain(ids[0]);
        expect(left).toContain(ids[1]);
        expect(left).not.toContain(ids[2]);
        // Every client protected: the registration is refused rather than evicting a connected one.
        for (const id of left) {
            deps.db
                .prepare(
                    'INSERT OR IGNORE INTO ai_connections (client_id, admin_id, scope, access_expires_at, refresh_expires_at, created_at) VALUES (?, ?, ?, 0, 0, ?)',
                )
                .run(id as string, deps.adminId, 'content:read', now);
        }
        expect(registerClient(deps.db, deps.settings.aiConnector, body, now + 2000)).toMatchObject({ ok: false });
    });

    it('limits the registrations per client address', async () => {
        const deps = await fixture();
        const register = (address: string) => handleRegister(registerRequest({ redirect_uris: [redirectUri] }), deps, address);
        for (let i = 0; i < 10; i++) expect((await register('198.51.100.1')).status).toBe(201);
        const refused = await register('198.51.100.1');
        expect(refused.status).toBe(429);
        expect(refused.headers.get('retry-after')).toMatch(/^\d+$/);
        expect((await register('198.51.100.2')).status).toBe(201);
    });

    it('refuses a client that wants to authenticate with a secret, and a body that is not JSON', async () => {
        const deps = await fixture();
        const secret = await handleRegister(
            registerRequest({ redirect_uris: [redirectUri], token_endpoint_auth_method: 'client_secret_basic' }),
            deps,
            clientIp,
        );
        expect(await secret.json()).toMatchObject({ error: 'invalid_client_metadata' });
        const broken = await handleRegister(new Request('https://app.example.com/oauth/register', { method: 'POST', body: '{nope' }), deps, clientIp);
        expect(broken.status).toBe(400);
    });

    it('follows AI_CONNECTOR_REDIRECT_DOMAINS', async () => {
        const deps = await fixture({ AI_CONNECTOR_REDIRECT_DOMAINS: 'assistant.example.org' });
        expect((await handleRegister(registerRequest({ redirect_uris: [redirectUri] }), deps, clientIp)).status).toBe(400);
        expect((await handleRegister(registerRequest({ redirect_uris: ['https://assistant.example.org/cb'] }), deps, clientIp)).status).toBe(201);
    });
});

describe('authorization request and PKCE', () => {
    it('requires a code_challenge and the S256 method', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const without = authorizeParams(clientId);
        without.delete('code_challenge');
        expect(checkAuthorizeRequest(deps.db, resource, without)).toMatchObject({
            ok: false,
            kind: 'redirect',
            error: 'invalid_request',
            state: 'xyz',
        });
        expect(checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId, { code_challenge_method: 'plain' }))).toMatchObject({
            ok: false,
            error: 'invalid_request',
        });
        expect(checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId))).toMatchObject({ ok: true });
    });

    it('never redirects to an unregistered address or for an unknown client', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        expect(checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId, { redirect_uri: 'https://claude.ai/other' }))).toMatchObject({
            ok: false,
            kind: 'page',
        });
        expect(checkAuthorizeRequest(deps.db, resource, authorizeParams('nobody'))).toMatchObject({ ok: false, kind: 'page' });
    });

    it('grants only reading when the request names no scope', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const plain = checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId));
        expect(plain.ok && plain.request.scope).toEqual(['content:read']);
        const blank = checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId, { scope: '  ' }));
        expect(blank.ok && blank.request.scope).toEqual(['content:read']);
    });

    it('limits the scope to the supported ones and a resource to this server', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const narrowed = checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId, { scope: 'content:read admin' }));
        expect(narrowed.ok && narrowed.request.scope).toEqual(['content:read']);
        expect(checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId, { scope: 'admin' }))).toMatchObject({
            ok: false,
            error: 'invalid_scope',
        });
        expect(checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId, { resource: 'https://other.example/mcp' }))).toMatchObject({
            ok: false,
            error: 'invalid_target',
        });
    });

    it('refuses a token request with a wrong verifier, and a code only once', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const check = checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId));
        if (!check.ok) throw new Error('unexpected');
        const code = issueAuthorizationCode(deps.db, check.request, deps.adminId);
        const exchange = (codeVerifier: string) =>
            handleToken(
                tokenRequest({ grant_type: 'authorization_code', code, code_verifier: codeVerifier, client_id: clientId, redirect_uri: redirectUri }),
                deps,
            );
        const wrong = await exchange('b'.repeat(43));
        expect(wrong.status).toBe(400);
        expect(await wrong.json()).toMatchObject({ error: 'invalid_grant' });
        // The failed attempt used the code up.
        expect(await (await exchange(verifier)).json()).toMatchObject({ error: 'invalid_grant' });
        expect(pkceChallenge(verifier)).toHaveLength(43);
    });

    it('refuses an exchange without a verifier, for another client or another redirect address, and an expired code', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const check = checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId));
        if (!check.ok) throw new Error('unexpected');
        const issue = (now?: number) => issueAuthorizationCode(deps.db, check.request, deps.adminId, now);
        const attempt = async (code: string, extra: Record<string, string>) =>
            (
                await handleToken(
                    tokenRequest({ grant_type: 'authorization_code', code, client_id: clientId, redirect_uri: redirectUri, ...extra }),
                    deps,
                )
            ).json();
        expect(await attempt(issue(), {})).toMatchObject({ error: 'invalid_request' });
        expect(await attempt(issue(), { code_verifier: verifier, client_id: 'other' })).toMatchObject({ error: 'invalid_grant' });
        expect(await attempt(issue(), { code_verifier: verifier, redirect_uri: 'https://claude.ai/other' })).toMatchObject({
            error: 'invalid_grant',
        });
        expect(await attempt(issue(Date.now() - 10 * 60_000), { code_verifier: verifier })).toMatchObject({ error: 'invalid_grant' });
        expect(await attempt(issue(), { code_verifier: verifier })).toMatchObject({ token_type: 'Bearer' });
    });

    it('refuses an unknown grant type', async () => {
        const deps = await fixture();
        const response = await handleToken(tokenRequest({ grant_type: 'password', username: 'a', password: 'b' }), deps);
        expect(await response.json()).toMatchObject({ error: 'unsupported_grant_type' });
    });
});

describe('tokens', () => {
    it('stores only hashes of the tokens', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        const stored = JSON.stringify(rows(deps.db, 'SELECT * FROM ai_connections'));
        expect(stored).not.toContain(tokens.access_token);
        expect(stored).not.toContain(tokens.refresh_token);
        expect(authenticate(deps.db, tokens.access_token)).toMatchObject({
            adminEmail: 'admin@example.com',
            clientName: 'Claude',
            scopes: ['content:read', 'content:write'],
        });
        expect(JSON.stringify(rows(deps.db, 'SELECT * FROM oauth_codes'))).toBe('[]');
    });

    it('lets an access token expire and renews it with the refresh token, which rotates', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        const ttl = deps.settings.aiConnector.accessTokenTtlMs;
        expect(authenticate(deps.db, tokens.access_token, Date.now() + ttl + 1000)).toBeUndefined();

        const refreshed = await (
            await handleToken(tokenRequest({ grant_type: 'refresh_token', refresh_token: tokens.refresh_token, client_id: tokens.clientId }), deps)
        ).json();
        expect(refreshed.access_token).not.toBe(tokens.access_token);
        expect(authenticate(deps.db, refreshed.access_token)).toBeDefined();
        // The first tokens are dead; the old refresh token cannot be used again.
        expect(authenticate(deps.db, tokens.access_token)).toBeUndefined();
        const again = await handleToken(tokenRequest({ grant_type: 'refresh_token', refresh_token: tokens.refresh_token }), deps);
        expect(await again.json()).toMatchObject({ error: 'invalid_grant' });
    });

    it('ends the connection when a refresh token that was already rotated is presented again', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        const refreshed = await (await handleToken(tokenRequest({ grant_type: 'refresh_token', refresh_token: tokens.refresh_token }), deps)).json();
        const replay = await handleToken(tokenRequest({ grant_type: 'refresh_token', refresh_token: tokens.refresh_token }), deps);
        expect(await replay.json()).toMatchObject({ error: 'invalid_grant' });
        // The legitimate holder of the newest tokens is cut off too: somebody else had a copy.
        expect(authenticate(deps.db, refreshed.access_token)).toBeUndefined();
        const next = await handleToken(tokenRequest({ grant_type: 'refresh_token', refresh_token: refreshed.refresh_token }), deps);
        expect(await next.json()).toMatchObject({ error: 'invalid_grant' });
        expect(listConnections(deps.db)).toEqual([]);
    });

    it('lets a refresh narrow the scope but never widen it', async () => {
        const deps = await fixture();
        const tokens = await connect(deps, { scope: 'content:read' });
        expect(tokens.scope).toBe('content:read');
        const widen = await handleToken(
            tokenRequest({ grant_type: 'refresh_token', refresh_token: tokens.refresh_token, scope: 'content:read content:write' }),
            deps,
        );
        expect(await widen.json()).toMatchObject({ error: 'invalid_scope' });
    });
});

describe('revocation', () => {
    it('kills the access token and the refresh token at once', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        const [connection] = listConnections(deps.db);
        expect(connection).toMatchObject({ clientName: 'Claude', adminEmail: 'admin@example.com' });
        expect(revokeConnection(deps.db, connection!.id)).toBe(true);
        expect(authenticate(deps.db, tokens.access_token)).toBeUndefined();
        const refresh = await handleToken(tokenRequest({ grant_type: 'refresh_token', refresh_token: tokens.refresh_token }), deps);
        expect(await refresh.json()).toMatchObject({ error: 'invalid_grant' });
        expect(listConnections(deps.db)).toEqual([]);
        expect(revokeConnection(deps.db, connection!.id)).toBe(false);
    });

    it('also ends the connections of an admin whose password was reset', async () => {
        const deps = await fixture();
        const tokens = await connect(deps);
        await resetAdminPassword(deps.db, 'admin@example.com', 'another correct horse battery', cheapCost);
        expect(authenticate(deps.db, tokens.access_token)).toBeUndefined();
    });

    it('also drops an authorization code approved before the password reset', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const check = checkAuthorizeRequest(deps.db, resource, authorizeParams(clientId));
        if (!check.ok) throw new Error('check failed');
        const code = issueAuthorizationCode(deps.db, check.request, deps.adminId);
        await resetAdminPassword(deps.db, 'admin@example.com', 'another correct horse battery', cheapCost);
        const exchange = await handleToken(
            tokenRequest({ grant_type: 'authorization_code', code, code_verifier: verifier, client_id: clientId, redirect_uri: redirectUri }),
            deps,
        );
        expect(await exchange.json()).toMatchObject({ error: 'invalid_grant' });
        expect(listConnections(deps.db)).toEqual([]);
    });
});

describe('the consent page logic', () => {
    it('sends a code with the state on approval and access_denied on refusal', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const admin = { id: deps.adminId, email: 'admin@example.com' };
        const approved = decideAuthorization(deps.db, resource, authorizeParams(clientId), admin, 'approve');
        expect(approved.ok && new URL(approved.redirectTo).searchParams.get('code')).toBeTruthy();
        expect(approved.ok && new URL(approved.redirectTo).searchParams.get('state')).toBe('xyz');
        const denied = decideAuthorization(deps.db, resource, authorizeParams(clientId), admin, 'deny');
        expect(denied.ok && new URL(denied.redirectTo).searchParams.get('error')).toBe('access_denied');
        // A forged post without PKCE gets no code.
        const forged = authorizeParams(clientId);
        forged.delete('code_challenge');
        const refused = decideAuthorization(deps.db, resource, forged, admin, 'approve');
        expect(refused.ok && new URL(refused.redirectTo).searchParams.get('code')).toBeNull();
    });

    it('refuses a post without the switch (404), from another site (403) and without a session (401)', async () => {
        const deps = await fixture();
        const clientId = await registerAssistant(deps);
        const admin = { id: deps.adminId, email: 'admin@example.com' };
        const post = (origin?: string) =>
            new Request('https://app.example.com/oauth/authorize', {
                method: 'POST',
                headers: origin ? { Origin: origin } : {},
                body: new URLSearchParams({ ...Object.fromEntries(authorizeParams(clientId)), decision: 'approve' }),
            });
        expect(await readConsentPost(post(), settingsWith({ AI_CONNECTOR_ENABLED: 'false' }), admin)).toEqual({ ok: false, status: 404 });
        expect(await readConsentPost(post('https://evil.example'), deps.settings, admin)).toEqual({ ok: false, status: 403 });
        expect(await readConsentPost(post('https://app.example.com'), deps.settings, undefined)).toEqual({ ok: false, status: 401 });
        const ok = await readConsentPost(post('https://app.example.com'), deps.settings, admin);
        expect(ok.ok && ok.decision).toBe('approve');
        expect(ok.ok && ok.params.get('client_id')).toBe(clientId);
        expect(ok.ok && ok.params.has('decision')).toBe(false);
    });

    it('picks Czech or English and keeps the post-login redirect on the consent page', () => {
        expect(pickLanguage(new URL('https://a.test/oauth/authorize'), 'cs-CZ,cs;q=0.9')).toBe('cs');
        expect(pickLanguage(new URL('https://a.test/oauth/authorize'), 'en-US')).toBe('en');
        expect(pickLanguage(new URL('https://a.test/oauth/authorize?lang=cs'), 'en-US')).toBe('cs');
        expect(safeLoginNext('/oauth/authorize?client_id=1')).toBe('/oauth/authorize?client_id=1');
        for (const bad of ['/admin', '//evil.example', 'https://evil.example', '/oauth/authorize?x=\\evil', undefined, null])
            expect(safeLoginNext(bad)).toBeUndefined();
    });
});
