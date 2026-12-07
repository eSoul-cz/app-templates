import { expect, test } from '@playwright/test';
import { expectNoAxeViolations, openStory } from './a11y-harness';

// Every story state of the catalogue (the template's and the project's) (closed, open, disabled, loading, every variant) gets an axe scan, in light and dark.
test('every story passes axe in light and dark', async ({ page, request }) => {
    // One scan per story and scheme: the catalogue is long, so the default 30 s is not enough.
    test.setTimeout(240_000);
    const index = (await (await request.get('/index.json')).json()) as {
        entries: Record<string, { id: string; type: string }>;
    };
    const ids = Object.values(index.entries)
        .filter((entry) => entry.type === 'story')
        .map((entry) => entry.id);
    expect(ids.length).toBeGreaterThan(20);

    for (const scheme of ['light', 'dark'] as const) {
        await page.emulateMedia({ colorScheme: scheme });
        for (const id of ids) {
            await openStory(page, id);
            await expectNoAxeViolations(page, `${id} (${scheme})`);
        }
    }
});
