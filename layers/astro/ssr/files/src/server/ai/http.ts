import type { Database } from '../Database.ts';
import type { Settings } from '../Settings.ts';
import { issueTokens, registerClient } from './OAuth.ts';
import type { ToolRateLimit } from './RateLimit.ts';
import { scopes } from './scopes.ts';

/**
 * The HTTP side of the OAuth server: discovery documents (RFC 9728 and RFC 8414), dynamic client registration (RFC 7591)
 * and the token endpoint. Request in, response out, no Astro: the endpoint files under `src/pages/` only call these.
 * Every handler answers 404 while the switch `AI_CONNECTOR_ENABLED` is off.
 */
export const mcpPath = '/mcp';

/**
 * The answers carry no cookies, only bearer tokens, so any origin may call `/mcp` and the discovery documents. The token
 * exchange is server to server (as Claude and ChatGPT do it): Astro's origin check refuses a cross-site form post to
 * `/oauth/token` with 403, so a client that runs in a browser cannot use it, and that check stays on.
 */
export const corsHeaders = {
    'Access-Control-Allow-Origin': '*',
    'Access-Control-Allow-Methods': 'GET, POST, OPTIONS',
    'Access-Control-Allow-Headers': 'Authorization, Content-Type, MCP-Protocol-Version, Mcp-Session-Id',
    'Access-Control-Expose-Headers': 'WWW-Authenticate',
} as const;

export const notFound = (): Response => new Response(null, { status: 404 });

export const resourceUrl = (settings: Settings) => `${settings.siteUrl}${mcpPath}`;
export const protectedResourceMetadataUrl = (settings: Settings) => `${settings.siteUrl}/.well-known/oauth-protected-resource`;

const json = (body: unknown, status = 200, extra: Record<string, string> = {}): Response =>
    new Response(JSON.stringify(body), {
        status,
        headers: { 'Content-Type': 'application/json', 'Cache-Control': 'no-store', ...corsHeaders, ...extra },
    });

const oauthError = (error: string, description: string, status = 400) => json({ error, error_description: description }, status);

const preflight = () => new Response(null, { status: 204, headers: corsHeaders });

export interface HttpDeps {
    readonly db: Database;
    readonly settings: Settings;
}

export interface RegisterDeps extends HttpDeps {
    /** Registrations per client address (10 per minute in `aiDeps`). */
    readonly registerLimit: ToolRateLimit;
}

/** RFC 9728: which resource this is and who issues tokens for it. */
export function protectedResourceMetadata(request: Request, { settings }: HttpDeps): Response {
    if (!settings.aiConnector.enabled) return notFound();
    if (request.method === 'OPTIONS') return preflight();
    return json({
        resource: resourceUrl(settings),
        authorization_servers: [settings.siteUrl],
        scopes_supported: scopes,
        bearer_methods_supported: ['header'],
    });
}

/** RFC 8414: where to register, authorize and fetch a token. */
export function authorizationServerMetadata(request: Request, { settings }: HttpDeps): Response {
    if (!settings.aiConnector.enabled) return notFound();
    if (request.method === 'OPTIONS') return preflight();
    return json({
        issuer: settings.siteUrl,
        authorization_endpoint: `${settings.siteUrl}/oauth/authorize`,
        token_endpoint: `${settings.siteUrl}/oauth/token`,
        registration_endpoint: `${settings.siteUrl}/oauth/register`,
        response_types_supported: ['code'],
        grant_types_supported: ['authorization_code', 'refresh_token'],
        code_challenge_methods_supported: ['S256'],
        scopes_supported: scopes,
        token_endpoint_auth_methods_supported: ['none'],
    });
}

/** `POST /oauth/register`: a public client with redirect addresses on the allowlist, limited per client address. */
export async function handleRegister(request: Request, { db, settings, registerLimit }: RegisterDeps, clientAddress: string): Promise<Response> {
    if (!settings.aiConnector.enabled) return notFound();
    if (request.method === 'OPTIONS') return preflight();
    if (request.method !== 'POST') return new Response(null, { status: 405, headers: { Allow: 'POST', ...corsHeaders } });
    const rate = registerLimit.hit(clientAddress);
    if (!rate.allowed) {
        return json({ error: 'too_many_requests', error_description: 'Too many registrations. Try again later.' }, 429, {
            'Retry-After': String(rate.retryAfterSeconds),
        });
    }
    let body: unknown;
    try {
        body = JSON.parse(await request.text());
    } catch {
        return oauthError('invalid_client_metadata', 'The body must be JSON.');
    }
    const result = registerClient(db, settings.aiConnector, body);
    if (!result.ok) return oauthError(result.error, result.description);
    return json(
        {
            client_id: result.client.id,
            client_id_issued_at: Math.floor(result.issuedAt / 1000),
            client_name: result.client.name,
            redirect_uris: result.client.redirectUris,
            grant_types: ['authorization_code', 'refresh_token'],
            response_types: ['code'],
            token_endpoint_auth_method: 'none',
            scope: scopes.join(' '),
        },
        201,
    );
}

/** `POST /oauth/token` (form encoded): the authorization code with its PKCE verifier, or a refresh token. */
export async function handleToken(request: Request, { db, settings }: HttpDeps): Promise<Response> {
    if (!settings.aiConnector.enabled) return notFound();
    if (request.method === 'OPTIONS') return preflight();
    if (request.method !== 'POST') return new Response(null, { status: 405, headers: { Allow: 'POST', ...corsHeaders } });
    const params = new URLSearchParams(await request.text());
    const result = issueTokens(db, settings.aiConnector, resourceUrl(settings), params);
    return result.ok ? json(result.response) : oauthError(result.error, result.description);
}
