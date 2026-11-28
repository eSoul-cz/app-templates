import type { APIRoute } from 'astro';
import { handleToken } from '../../server/ai/http.ts';
import { aiDeps } from '../../server/runtime.ts';

// The token endpoint of the AI connector: authorization code with PKCE, refresh token.
export const ALL: APIRoute = ({ request }) => handleToken(request, aiDeps());
