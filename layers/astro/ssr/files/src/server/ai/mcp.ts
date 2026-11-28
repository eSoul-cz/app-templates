import { McpServer } from '@modelcontextprotocol/sdk/server/mcp.js';
import { WebStandardStreamableHTTPServerTransport } from '@modelcontextprotocol/sdk/server/webStandardStreamableHttp.js';
import { CallToolRequestSchema, ErrorCode, ListToolsRequestSchema, McpError } from '@modelcontextprotocol/sdk/types.js';
import { z } from 'astro/zod';
import type { Settings } from '../Settings.ts';
import { recordToolCall, type ToolCallStatus } from './Audit.ts';
import { corsHeaders, notFound, protectedResourceMetadataUrl, type RegisterDeps } from './http.ts';
import { authenticate, type Principal } from './OAuth.ts';
import type { ToolRateLimit } from './RateLimit.ts';
import { tools, type Tool } from './tools.ts';

export interface AiDeps extends RegisterDeps {
    readonly rateLimit: ToolRateLimit;
}

const maxToolNameLength = 100;

const unauthorized = (settings: Settings, error?: string): Response =>
    new Response(JSON.stringify({ error: error ?? 'unauthorized' }), {
        status: 401,
        headers: {
            'Content-Type': 'application/json',
            'WWW-Authenticate': `Bearer resource_metadata="${protectedResourceMetadataUrl(settings)}"${error ? `, error="${error}"` : ''}`,
            ...corsHeaders,
        },
    });

const toolList = (tool: Tool) => ({
    name: tool.name,
    title: tool.title,
    description: tool.description,
    inputSchema: z.toJSONSchema(tool.input) as { type: 'object' },
    annotations: { readOnlyHint: tool.readOnly, destructiveHint: false, openWorldHint: false },
});

const asResult = (data: Record<string, unknown>, isError: boolean) => ({
    content: [{ type: 'text' as const, text: JSON.stringify(data) }],
    structuredContent: data,
    isError,
});

/** A server for one request (stateless): the principal is known, so the handlers close over it. */
function createServer(deps: AiDeps, principal: Principal): McpServer {
    // The low-level protocol handlers of `.server`: the call order below (rate limit, scope, input, audit) is ours, so the tools are not registered with `registerTool`.
    const mcp = new McpServer({ name: 'app-connector', version: '1.0.0' }, { capabilities: { tools: {} } });
    const { server } = mcp;
    server.setRequestHandler(ListToolsRequestSchema, () => ({ tools: tools.map(toolList) }));
    server.setRequestHandler(CallToolRequestSchema, (request) => {
        const { name, arguments: args } = request.params;
        const audit = (status: ToolCallStatus, message?: string) =>
            recordToolCall(deps.db, {
                connectionId: principal.connectionId,
                adminId: principal.adminId,
                clientName: principal.clientName,
                // The name comes from the caller: cut it so an unknown one cannot fill the log.
                tool: name.slice(0, maxToolNameLength),
                status,
                arguments: args ?? {},
                message,
            });
        // Order: the rate limit (every call counts, an unknown tool too), the tool, the scope, the input; only then the tool runs.
        const rate = deps.rateLimit.hit(String(principal.connectionId));
        if (!rate.allowed) {
            audit('rate_limited');
            return asResult(
                {
                    code: 'rate_limited',
                    message: `Too many calls. Try again in ${rate.retryAfterSeconds} s.`,
                    retry_after_seconds: rate.retryAfterSeconds,
                },
                true,
            );
        }
        const tool = tools.find((candidate) => candidate.name === name);
        if (!tool) {
            audit('invalid', 'Unknown tool.');
            throw new McpError(ErrorCode.InvalidParams, `Unknown tool: ${name.slice(0, maxToolNameLength)}`);
        }
        if (!principal.scopes.includes(tool.scope)) {
            audit('denied', `Missing scope ${tool.scope}.`);
            return asResult(
                { code: 'insufficient_scope', message: `This connection was not granted the scope ${tool.scope}.`, scope: tool.scope },
                true,
            );
        }
        const input = tool.input.safeParse(args ?? {});
        if (!input.success) {
            const issues = input.error.issues.map((issue) => ({ field: issue.path.join('.'), message: issue.message }));
            audit('invalid', 'Invalid input.');
            return asResult({ code: 'invalid_input', message: 'The input is not valid; nothing was changed.', issues }, true);
        }
        try {
            const result = tool.run({ db: deps.db, principal }, input.data as Record<string, unknown>);
            audit(result.ok ? 'ok' : 'invalid', result.ok ? undefined : result.code);
            return result.ok ? asResult(result.data, false) : asResult({ code: result.code, message: result.message, ...result.details }, true);
        } catch (error) {
            console.error(`AI connector tool ${name} failed: ${String(error)}`);
            audit('error', 'The tool failed.');
            return asResult({ code: 'error', message: 'The tool failed. Nothing was changed.' }, true);
        }
    });
    return mcp;
}

/** `POST /mcp`: the MCP Streamable HTTP endpoint (stateless, JSON answers), behind the bearer token of the connector. */
export async function handleMcp(request: Request, deps: AiDeps): Promise<Response> {
    const { settings, db } = deps;
    if (!settings.aiConnector.enabled) return notFound();
    if (request.method === 'OPTIONS') return new Response(null, { status: 204, headers: corsHeaders });

    const header = request.headers.get('authorization') ?? '';
    const token = /^Bearer\s+(\S+)$/i.exec(header)?.[1];
    const principal = token ? authenticate(db, token) : undefined;
    if (!principal) return unauthorized(settings, token ? 'invalid_token' : undefined);

    if (request.method !== 'POST') {
        return new Response(null, { status: 405, headers: { Allow: 'POST', ...corsHeaders } });
    }
    const server = createServer(deps, principal);
    const transport = new WebStandardStreamableHTTPServerTransport({ sessionIdGenerator: undefined, enableJsonResponse: true });
    try {
        await server.connect(transport);
        const response = await transport.handleRequest(request, {
            authInfo: { token: '', clientId: principal.clientId, scopes: [...principal.scopes], expiresAt: Math.floor(principal.expiresAt / 1000) },
        });
        const headers = new Headers(response.headers);
        for (const [name, value] of Object.entries(corsHeaders)) headers.set(name, value);
        return new Response(response.body, { status: response.status, headers });
    } finally {
        await server.close();
    }
}
