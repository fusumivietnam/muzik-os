import { expect, test } from '@playwright/test';

for (const width of [1440, 390, 320]) {
    test(`published public details at ${width}px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.emulateMedia({ colorScheme: 'dark' });
        for (const [kind, title] of [
            ['artists', 'SYNTHETIC public —'],
            ['releases', 'SYNTHETIC public release'],
            ['recordings', 'SYNTHETIC public recording'],
        ]) {
            await page.goto('/' + kind);
            await page.getByRole('link', { name: title }).click();
            await expect(
                page.getByRole('heading', { name: title }),
            ).toBeVisible();
            await expect(
                page.getByText('SYNTHETIC public citation'),
            ).toBeVisible();
            await expect(
                page.getByRole('heading', { name: 'Sources' }),
            ).toBeVisible();
            expect(
                await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth <=
                        document.documentElement.clientWidth,
                ),
            ).toBe(true);
        }
        await page.goto('/search?q=SYNTHETIC%20public');
        await expect(
            page.getByRole('link', { name: 'SYNTHETIC public recording' }),
        ).toBeVisible();
    });
}
