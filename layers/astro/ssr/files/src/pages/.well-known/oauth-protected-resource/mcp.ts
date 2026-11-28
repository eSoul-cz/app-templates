import type { APIRoute } from 'astro';
import { protectedResourceMetadata } from '../../../server/ai/http.ts';
import { aiDeps } from '../../../server/runtime.ts';

export const ALL: APIRoute = ({ request }) => protectedResourceMetadata(request, aiDeps());
