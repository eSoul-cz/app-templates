import { expect, test } from '@playwright/test';
import { openStory, pressTab } from '../a11y-harness';

test.describe('AppButton', () => {
    test('a link that turns loading keeps the focus and its place in the tab order, and ignores activation', async ({ page }) => {
        await openStory(page, 'components-appbutton--link-starts-loading');
        const link = page.getByRole('link', { name: 'Export the report' });
        await link.focus();
        await page.keyboard.press('Enter');
        await expect(link).toHaveAttribute('aria-busy', 'true');
        await expect(link).toHaveAttribute('aria-disabled', 'true');
        await expect(link).toBeFocused();

        // Still in the tab order: away and back with the keyboard.
        await page.keyboard.press('Shift+Tab');
        await pressTab(page);
        await expect(link).toBeFocused();

        const before = page.url();
        await page.keyboard.press('Enter');
        // `aria-disabled` makes Playwright wait for an enabled element: the click is forced, as a user's would land anyway.
        await link.click({ force: true });
        expect(page.url()).toBe(before);
    });
});
