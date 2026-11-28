import type { APIRoute } from 'astro';
import { handleRegister } from '../../server/ai/http.ts';
import { aiDeps } from '../../server/runtime.ts';

// Dynamic client registration of the AI connector (RFC 7591).
export const ALL: APIRoute = ({ request, clientAddress }) => handleRegister(request, aiDeps(), clientAddress);
