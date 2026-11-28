import type { APIRoute } from 'astro';
import { handleMcp } from '../server/ai/mcp.ts';
import { aiDeps } from '../server/runtime.ts';

// The MCP endpoint of the AI connector (answers 404 while AI_CONNECTOR_ENABLED is off). Everything is in `src/server/ai/`.
export const ALL: APIRoute = ({ request }) => handleMcp(request, aiDeps());
