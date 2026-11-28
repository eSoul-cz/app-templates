import type { APIRoute } from 'astro';
import { protectedResourceMetadata } from '../../server/ai/http.ts';
import { aiDeps } from '../../server/runtime.ts';

// RFC 9728 metadata of the MCP server; `/mcp` below is the same document at the path-suffixed address clients try first.
export const ALL: APIRoute = ({ request }) => protectedResourceMetadata(request, aiDeps());
