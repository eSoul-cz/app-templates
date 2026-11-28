import { transaction, type Database } from '../Database.ts';
import type { AiConnectorSettings } from '../Settings.ts';
import { parseScopes, scopes, type Scope } from './scopes.ts';
import { hashToken, pkceChallenge, randomToken, safeEqual } from './tokens.ts';

/**
 * The OAuth 2.1 authorization server of the connector (the MCP authorization spec): dynamic client registration of public
 * clients, authorization code with PKCE (S256 only), refresh tokens that rotate, and the lookup of an access token. Plain
 * functions over the database: the endpoints (`endpoints.ts`) and the consent page call them, the tests need no HTTP.
 */

const codeTtlMs = 5 * 60_000;
const maxClients = 500;
const maxRedirectUris = 5;

export interface Client {
    readonly id: string;
    readonly name: string;
    readonly redirectUris: readonly string[];
}

export type RegisterResult =
    | { readonly ok: true; readonly client: Client; readonly issuedAt: number }
    | { readonly ok: false; readonly error: 'invalid_redirect_uri' | 'invalid_client_metadata'; readonly description: string };

const isRecord = (value: unknown): value is Record<string, unknown> => typeof value === 'object' && value !== null && !Array.isArray(value);

/** `https://` on a host of the allowlist (exact hostname), no fragment, no credentials. */
export function isAllowedRedirectUri(value: string, domains: readonly string[]): boolean {
    if (!URL.canParse(value)) return false;
    const url = new URL(value);
    return url.protocol === 'https:' && url.hash === '' && url.username === '' && url.password === '' && domains.includes(url.hostname.toLowerCase());
}

/** Dynamic client registration (RFC 7591). Anybody can call it, so the redirect URIs are the gate: only the allowlist passes. */
export function registerClient(db: Database, settings: AiConnectorSettings, body: unknown, now = Date.now()): RegisterResult {
    if (!isRecord(body)) return { ok: false, error: 'invalid_client_metadata', description: 'The body must be a JSON object.' };
    const uris = body.redirect_uris;
    if (!Array.isArray(uris) || uris.length === 0 || uris.length > maxRedirectUris || !uris.every((uri): uri is string => typeof uri === 'string')) {
        return { ok: false, error: 'invalid_redirect_uri', description: `redirect_uris must be a list of 1 to ${maxRedirectUris} addresses.` };
    }
    if (!uris.every((uri) => isAllowedRedirectUri(uri, settings.redirectDomains))) {
        return { ok: false, error: 'invalid_redirect_uri', description: 'A redirect address is not on an allowed https domain.' };
    }
    const method = body.token_endpoint_auth_method;
    if (method !== undefined && method !== 'none') {
        return { ok: false, error: 'invalid_client_metadata', description: 'Only public clients (token_endpoint_auth_method "none") are supported.' };
    }
    // Control characters out of a name that the consent page and the admin show.
    const name = (typeof body.client_name === 'string' ? body.client_name.replace(/\p{Cc}/gu, ' ').trim() : '').slice(0, 100) || 'Assistant';

    // The registration is open: cap the table, and forget clients that never got connected.
    db.prepare(
        `DELETE FROM oauth_clients WHERE created_at < ? AND NOT EXISTS (SELECT 1 FROM ai_connections WHERE client_id = oauth_clients.id)
         AND NOT EXISTS (SELECT 1 FROM oauth_codes WHERE client_id = oauth_clients.id)`,
    ).run(now - 24 * 60 * 60_000);
    const { count } = db.prepare('SELECT COUNT(*) AS count FROM oauth_clients').get() as { count: number };
    if (count >= maxClients) {
        // Full: make room by evicting the oldest client with no connection and no live code, so a flood of registrations cannot
        // lock the registration for everybody (it only pushes out other clients that never got connected).
        const evicted = db
            .prepare(
                `DELETE FROM oauth_clients WHERE id = (
                     SELECT id FROM oauth_clients
                     WHERE NOT EXISTS (SELECT 1 FROM ai_connections WHERE client_id = oauth_clients.id)
                       AND NOT EXISTS (SELECT 1 FROM oauth_codes WHERE client_id = oauth_clients.id AND expires_at > ?)
                     ORDER BY created_at ASC, rowid ASC LIMIT 1)`,
            )
            .run(now);
        if (Number(evicted.changes) === 0) {
            return { ok: false, error: 'invalid_client_metadata', description: 'Too many registered clients. Try again later.' };
        }
    }

    const client: Client = { id: randomToken(), name, redirectUris: [...new Set(uris)] };
    db.prepare('INSERT INTO oauth_clients (id, name, redirect_uris, created_at) VALUES (?, ?, ?, ?)').run(
        client.id,
        client.name,
        JSON.stringify(client.redirectUris),
        now,
    );
    return { ok: true, client, issuedAt: now };
}

export function findClient(db: Database, id: string): Client | undefined {
    const row = db.prepare('SELECT id, name, redirect_uris FROM oauth_clients WHERE id = ?').get(id) as
        { id: string; name: string; redirect_uris: string } | undefined;
    return row && { id: row.id, name: row.name, redirectUris: JSON.parse(row.redirect_uris) as string[] };
}

export interface AuthorizeRequest {
    readonly client: Client;
    readonly redirectUri: string;
    readonly scope: readonly Scope[];
    readonly state: string | null;
    readonly codeChallenge: string;
    readonly resource: string | null;
}

export type AuthorizeCheck =
    | { readonly ok: true; readonly request: AuthorizeRequest }
    // The client or the redirect address is not trustworthy: show an error, never redirect there.
    | { readonly ok: false; readonly kind: 'page'; readonly message: string }
    // A valid redirect address: the error goes back to the client (RFC 6749 4.1.2.1).
    | {
          readonly ok: false;
          readonly kind: 'redirect';
          readonly redirectUri: string;
          readonly state: string | null;
          readonly error: string;
          readonly description: string;
      };

/** Checks an authorization request. PKCE with S256 is required (OAuth 2.1); the redirect address must be one the client registered. */
export function checkAuthorizeRequest(db: Database, resource: string, params: URLSearchParams): AuthorizeCheck {
    const client = findClient(db, params.get('client_id') ?? '');
    const redirectUri = params.get('redirect_uri') ?? '';
    if (!client) return { ok: false, kind: 'page', message: 'unknown_client' };
    if (!client.redirectUris.includes(redirectUri)) return { ok: false, kind: 'page', message: 'bad_redirect_uri' };
    const state = params.get('state');
    const fail = (error: string, description: string): AuthorizeCheck => ({ ok: false, kind: 'redirect', redirectUri, state, error, description });

    if (params.get('response_type') !== 'code') return fail('unsupported_response_type', 'Only response_type=code is supported.');
    const challenge = params.get('code_challenge') ?? '';
    if (challenge === '') return fail('invalid_request', 'PKCE is required: send a code_challenge.');
    if (params.get('code_challenge_method') !== 'S256') return fail('invalid_request', 'PKCE with the S256 method is required.');
    if (!/^[A-Za-z0-9_-]{43}$/.test(challenge)) return fail('invalid_request', 'The code_challenge is not a SHA-256 value in base64url.');
    const requested = params.get('scope');
    // Least privilege: without a `scope` only reading is granted.
    const granted = requested === null || requested.trim() === '' ? (['content:read'] as Scope[]) : parseScopes(requested);
    if (granted.length === 0) return fail('invalid_scope', `Supported scopes: ${scopes.join(', ')}.`);
    const target = params.get('resource');
    if (target !== null && target !== resource) return fail('invalid_target', 'The resource is not this server.');

    return { ok: true, request: { client, redirectUri, scope: granted, state, codeChallenge: challenge, resource: target } };
}

/** The user approved: a single-use code for the request. */
export function issueAuthorizationCode(db: Database, request: AuthorizeRequest, adminId: number, now = Date.now()): string {
    const code = randomToken();
    db.prepare('DELETE FROM oauth_codes WHERE expires_at <= ?').run(now);
    db.prepare(
        'INSERT INTO oauth_codes (code_hash, client_id, admin_id, redirect_uri, scope, code_challenge, resource, expires_at) VALUES (?, ?, ?, ?, ?, ?, ?, ?)',
    ).run(
        hashToken(code),
        request.client.id,
        adminId,
        request.redirectUri,
        request.scope.join(' '),
        request.codeChallenge,
        request.resource,
        now + codeTtlMs,
    );
    return code;
}

export interface TokenResponse {
    readonly access_token: string;
    readonly token_type: 'Bearer';
    readonly expires_in: number;
    readonly refresh_token: string;
    readonly scope: string;
}

export type TokenResult =
    | { readonly ok: true; readonly response: TokenResponse }
    | {
          readonly ok: false;
          readonly error: 'invalid_request' | 'invalid_grant' | 'invalid_scope' | 'unsupported_grant_type';
          readonly description: string;
      };

const failed = (error: Extract<TokenResult, { ok: false }>['error'], description: string): TokenResult => ({ ok: false, error, description });

const tokenResponse = (settings: AiConnectorSettings, access: string, refresh: string, scope: string): TokenResponse => ({
    access_token: access,
    token_type: 'Bearer',
    expires_in: Math.floor(settings.accessTokenTtlMs / 1000),
    refresh_token: refresh,
    scope,
});

/** The token endpoint: `authorization_code` (with the PKCE verifier) and `refresh_token`. */
export function issueTokens(db: Database, settings: AiConnectorSettings, resource: string, params: URLSearchParams, now = Date.now()): TokenResult {
    const grant = params.get('grant_type');
    if (grant === 'authorization_code') return exchangeCode(db, settings, resource, params, now);
    if (grant === 'refresh_token') return refreshTokens(db, settings, params, now);
    return failed('unsupported_grant_type', 'Use authorization_code or refresh_token.');
}

function exchangeCode(db: Database, settings: AiConnectorSettings, resource: string, params: URLSearchParams, now: number): TokenResult {
    const code = params.get('code') ?? '';
    const verifier = params.get('code_verifier') ?? '';
    if (code === '' || verifier === '') return failed('invalid_request', 'code and code_verifier are required.');
    if (!/^[A-Za-z0-9._~-]{43,128}$/.test(verifier)) return failed('invalid_request', 'The code_verifier is not valid (RFC 7636).');

    return transaction(db, (): TokenResult => {
        const row = db
            .prepare('SELECT client_id, admin_id, redirect_uri, scope, code_challenge, resource, expires_at FROM oauth_codes WHERE code_hash = ?')
            .get(hashToken(code)) as
            | {
                  client_id: string;
                  admin_id: number;
                  redirect_uri: string;
                  scope: string;
                  code_challenge: string;
                  resource: string | null;
                  expires_at: number;
              }
            | undefined;
        // Single use: the code is gone whatever the rest of the check says.
        db.prepare('DELETE FROM oauth_codes WHERE code_hash = ?').run(hashToken(code));
        if (!row || row.expires_at <= now) return failed('invalid_grant', 'The code is unknown, used or expired.');
        if (row.client_id !== params.get('client_id') || row.redirect_uri !== params.get('redirect_uri')) {
            return failed('invalid_grant', 'The client or the redirect address does not match the authorization.');
        }
        if (!safeEqual(pkceChallenge(verifier), row.code_challenge))
            return failed('invalid_grant', 'The code_verifier does not match the code_challenge.');
        const target = params.get('resource');
        if (target !== null && target !== resource) return failed('invalid_grant', 'The resource is not this server.');

        const access = randomToken();
        const refresh = randomToken();
        db.prepare(
            `INSERT INTO ai_connections (client_id, admin_id, scope, access_hash, access_expires_at, refresh_hash, refresh_expires_at, created_at)
             VALUES (?, ?, ?, ?, ?, ?, ?, ?)`,
        ).run(
            row.client_id,
            row.admin_id,
            row.scope,
            hashToken(access),
            now + settings.accessTokenTtlMs,
            hashToken(refresh),
            now + settings.refreshTokenTtlMs,
            now,
        );
        return { ok: true, response: tokenResponse(settings, access, refresh, row.scope) };
    });
}

function refreshTokens(db: Database, settings: AiConnectorSettings, params: URLSearchParams, now: number): TokenResult {
    const refresh = params.get('refresh_token') ?? '';
    if (refresh === '') return failed('invalid_request', 'refresh_token is required.');
    return transaction(db, (): TokenResult => {
        const row = db
            .prepare('SELECT id, client_id, scope, refresh_expires_at FROM ai_connections WHERE refresh_hash = ? AND revoked_at IS NULL')
            .get(hashToken(refresh)) as { id: number; client_id: string; scope: string; refresh_expires_at: number } | undefined;
        if (!row) {
            // A refresh token that was already rotated is replayed: a copy of it exists somewhere it should not (OAuth 2.1 4.3.1),
            // so the whole connection ends.
            const reused = db
                .prepare('SELECT id FROM ai_connections WHERE previous_refresh_hash = ? AND revoked_at IS NULL')
                .get(hashToken(refresh)) as { id: number } | undefined;
            if (reused) revokeConnection(db, reused.id, now);
            return failed('invalid_grant', 'The refresh token is unknown, revoked or expired.');
        }
        if (row.refresh_expires_at <= now) return failed('invalid_grant', 'The refresh token is unknown, revoked or expired.');
        if (params.get('client_id') !== null && params.get('client_id') !== row.client_id)
            return failed('invalid_grant', 'The refresh token belongs to another client.');
        // A refresh may only narrow the scope.
        const requested = params.get('scope');
        const granted = requested === null ? parseScopes(row.scope) : parseScopes(requested);
        const allowed = parseScopes(row.scope);
        if (granted.length === 0 || !granted.every((scope) => allowed.includes(scope)))
            return failed('invalid_scope', 'The scope exceeds the original grant.');

        // Rotation: the old refresh token stops working with this call.
        const nextAccess = randomToken();
        const nextRefresh = randomToken();
        db.prepare(
            'UPDATE ai_connections SET access_hash = ?, access_expires_at = ?, refresh_hash = ?, refresh_expires_at = ?, scope = ?, previous_refresh_hash = ? WHERE id = ?',
        ).run(
            hashToken(nextAccess),
            now + settings.accessTokenTtlMs,
            hashToken(nextRefresh),
            now + settings.refreshTokenTtlMs,
            granted.join(' '),
            hashToken(refresh),
            row.id,
        );
        return { ok: true, response: tokenResponse(settings, nextAccess, nextRefresh, granted.join(' ')) };
    });
}

/** The assistant behind an access token: who it acts as and what it may do. */
export interface Principal {
    readonly connectionId: number;
    readonly adminId: number;
    readonly adminEmail: string;
    readonly clientId: string;
    readonly clientName: string;
    readonly scopes: readonly Scope[];
    readonly expiresAt: number;
}

const touchEveryMs = 60_000;

/** `undefined` for an unknown, expired or revoked token, or one of an admin who no longer exists. */
export function authenticate(db: Database, token: string, now = Date.now()): Principal | undefined {
    const row = db
        .prepare(
            `SELECT c.id, c.admin_id, c.client_id, c.scope, c.access_expires_at, c.last_used_at, a.email, o.name
             FROM ai_connections c JOIN admins a ON a.id = c.admin_id JOIN oauth_clients o ON o.id = c.client_id
             WHERE c.access_hash = ? AND c.revoked_at IS NULL AND c.access_expires_at > ?`,
        )
        .get(hashToken(token), now) as
        | {
              id: number;
              admin_id: number;
              client_id: string;
              scope: string;
              access_expires_at: number;
              last_used_at: number | null;
              email: string;
              name: string;
          }
        | undefined;
    if (!row) return undefined;
    if (row.last_used_at === null || now - row.last_used_at > touchEveryMs) {
        db.prepare('UPDATE ai_connections SET last_used_at = ? WHERE id = ?').run(now, row.id);
    }
    return {
        connectionId: row.id,
        adminId: row.admin_id,
        adminEmail: row.email,
        clientId: row.client_id,
        clientName: row.name,
        scopes: parseScopes(row.scope),
        expiresAt: row.access_expires_at,
    };
}

export interface Connection {
    readonly id: number;
    readonly clientName: string;
    readonly adminEmail: string;
    readonly scopes: readonly Scope[];
    readonly createdAt: number;
    readonly lastUsedAt: number | null;
}

/** The active connections of every admin (the template has no roles: an admin sees and revokes them all). */
export function listConnections(db: Database): Connection[] {
    const rows = db
        .prepare(
            `SELECT c.id, c.scope, c.created_at, c.last_used_at, a.email, o.name
             FROM ai_connections c JOIN admins a ON a.id = c.admin_id JOIN oauth_clients o ON o.id = c.client_id
             WHERE c.revoked_at IS NULL ORDER BY c.created_at DESC, c.id DESC`,
        )
        .all() as unknown as { id: number; scope: string; created_at: number; last_used_at: number | null; email: string; name: string }[];
    return rows.map((row) => ({
        id: row.id,
        clientName: row.name,
        adminEmail: row.email,
        scopes: parseScopes(row.scope),
        createdAt: row.created_at,
        lastUsedAt: row.last_used_at,
    }));
}

/** Ends a connection: the access and the refresh token stop working at once. Returns false when it does not exist or is revoked. */
export function revokeConnection(db: Database, id: number, now = Date.now()): boolean {
    const result = db
        .prepare(
            'UPDATE ai_connections SET revoked_at = ?, access_hash = NULL, refresh_hash = NULL, previous_refresh_hash = NULL WHERE id = ? AND revoked_at IS NULL',
        )
        .run(now, id);
    return Number(result.changes) > 0;
}

/** Ends every connection of an admin and drops their pending authorization codes: after a password reset, like the sessions. */
export function revokeAdminConnections(db: Database, adminId: number, now = Date.now()): void {
    db.prepare(
        'UPDATE ai_connections SET revoked_at = ?, access_hash = NULL, refresh_hash = NULL, previous_refresh_hash = NULL WHERE admin_id = ? AND revoked_at IS NULL',
    ).run(now, adminId);
    // A code approved before the reset must not be exchangeable after it.
    db.prepare('DELETE FROM oauth_codes WHERE admin_id = ?').run(adminId);
}
