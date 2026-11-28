import { describe, expect, it } from 'vitest';
import { resetAdminPassword } from '../src/server/Auth.ts';
import { cheapCost } from './helpers.ts';
import { handleRegister, handleToken, authorizationServerMetadata, protectedResourceMetadata } from '../src/server/ai/http.ts';
import { handleMcp } from '../src/server/ai/mcp.ts';
import { authenticate, checkAuthorizeRequest, issueAuthorizationCode, listConnections, revokeConnection } from '../src/server/ai/OAuth.ts';
import { decideAuthorization, pickLanguage, safeLoginNext } from '../src/server/ai/consent.ts';
import { pkceChallenge } from '../src/server/ai/tokens.ts';
import { parseSettings } from '../src/server/Settings.ts';
import { authorizeParams, connect, fixture, redirectUri, registerAssistant, registerRequest, rows, tokenRequest, verifier } from './ai-helpers.ts';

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
            handleRegister(registerRequest({ redirect_uris: [redirectUri] }), deps),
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
        const response = await handleRegister(registerRequest({ client_name: 'Claude', redirect_uris: [redirectUri] }), deps);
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
        const response = await handleRegister(registerRequest({ redirect_uris: uris }), deps);
        expect(response.status).toBe(400);
        expect(await response.json()).toMatchObject({ error: 'invalid_redirect_uri' });
        expect(rows(deps.db, 'SELECT * FROM oauth_clients')).toEqual([]);
    });

    it('refuses a client that wants to authenticate with a secret, and a body that is not JSON', async () => {
        const deps = await fixture();
        const secret = await handleRegister(
            registerRequest({ redirect_uris: [redirectUri], token_endpoint_auth_method: 'client_secret_basic' }),
            deps,
        );
        expect(await secret.json()).toMatchObject({ error: 'invalid_client_metadata' });
        const broken = await handleRegister(new Request('https://app.example.com/oauth/register', { method: 'POST', body: '{nope' }), deps);
        expect(broken.status).toBe(400);
    });

    it('follows AI_CONNECTOR_REDIRECT_DOMAINS', async () => {
        const deps = await fixture({ AI_CONNECTOR_REDIRECT_DOMAINS: 'assistant.example.org' });
        expect((await handleRegister(registerRequest({ redirect_uris: [redirectUri] }), deps)).status).toBe(400);
        expect((await handleRegister(registerRequest({ redirect_uris: ['https://assistant.example.org/cb'] }), deps)).status).toBe(201);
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

    it('picks Czech or English and keeps the post-login redirect on the consent page', () => {
        expect(pickLanguage(new URL('https://a.test/oauth/authorize'), 'cs-CZ,cs;q=0.9')).toBe('cs');
        expect(pickLanguage(new URL('https://a.test/oauth/authorize'), 'en-US')).toBe('en');
        expect(pickLanguage(new URL('https://a.test/oauth/authorize?lang=cs'), 'en-US')).toBe('cs');
        expect(safeLoginNext('/oauth/authorize?client_id=1')).toBe('/oauth/authorize?client_id=1');
        for (const bad of ['/admin', '//evil.example', 'https://evil.example', '/oauth/authorize?x=\\evil', undefined, null])
            expect(safeLoginNext(bad)).toBeUndefined();
    });
});
