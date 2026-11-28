import { describe, expect, it } from 'vitest';
import { applyAssistantChange, discardAssistantChange, revokeAssistant, type AssistantContext } from '../src/server/ai/assistant-actions.ts';
import { authenticate } from '../src/server/ai/OAuth.ts';
import { callTool, connect, fixture, settingsWith } from './ai-helpers.ts';

// The handlers behind the Astro actions `assistants.revoke`, `apply` and `discard`: no session is UNAUTHORIZED, a switched off connector NOT_FOUND.
const contextOf = async (env: Record<string, string> = {}, signedIn = true) => {
    const deps = await fixture(env);
    const context: AssistantContext = {
        db: deps.db,
        settings: deps.settings,
        admin: signedIn ? { id: deps.adminId, email: 'admin@example.com' } : undefined,
    };
    return { deps, context };
};

describe('the admin side of the assistants', () => {
    it.each([
        ['revoke', revokeAssistant],
        ['apply', applyAssistantChange],
        ['discard', discardAssistantChange],
    ])('refuses %s without a session', async (_name, handler) => {
        const { context } = await contextOf({}, false);
        expect(handler(context, 1)).toEqual({ refused: 'UNAUTHORIZED' });
    });

    it.each([
        ['revoke', revokeAssistant],
        ['apply', applyAssistantChange],
        ['discard', discardAssistantChange],
    ])('answers NOT_FOUND to %s while the connector is off, and the session is checked first', async (_name, handler) => {
        const { context } = await contextOf({ AI_CONNECTOR_ENABLED: 'false' });
        expect(handler(context, 1)).toEqual({ refused: 'NOT_FOUND' });
        expect(handler({ ...context, admin: undefined }, 1)).toEqual({ refused: 'UNAUTHORIZED' });
        expect(settingsWith({ AI_CONNECTOR_ENABLED: 'false' }).aiConnector.enabled).toBe(false);
    });

    it('revokes, applies and discards for a signed-in admin', async () => {
        const { deps, context } = await contextOf();
        const tokens = await connect(deps);
        expect(revokeAssistant(context, 1)).toEqual({ revoked: true });
        expect(authenticate(deps.db, tokens.access_token)).toBeUndefined();

        const other = await connect(deps, {}, 'Other');
        const propose = await callTool(deps, other.access_token, 'propose_redirect', { from: '/a', to: '/b', status: 301 });
        expect(propose.isError).toBe(false);
        expect(applyAssistantChange(context, 1)).toEqual({ status: 'applied' });
        expect(applyAssistantChange(context, 1)).toEqual({ status: 'notFound' });
        await callTool(deps, other.access_token, 'propose_redirect', { from: '/c', to: '/d', status: 301 });
        expect(discardAssistantChange(context, 2)).toEqual({ discarded: true });
    });
});
