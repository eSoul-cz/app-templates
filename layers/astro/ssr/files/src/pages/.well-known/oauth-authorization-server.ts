import type { APIRoute } from 'astro';
import { authorizationServerMetadata } from '../../server/ai/http.ts';
import { aiDeps } from '../../server/runtime.ts';

// RFC 8414 metadata of the authorization server.
export const ALL: APIRoute = ({ request }) => authorizationServerMetadata(request, aiDeps());
