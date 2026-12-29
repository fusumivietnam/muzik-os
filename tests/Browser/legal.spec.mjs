import { expect, test } from '@playwright/test';

for (const width of [1440, 390, 320]) {
    test(`synthetic legal navigation at ${width}px`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.goto('/');
        const nav = page.getByRole('navigation', {
            name: 'Legal information',
        });
        await expect(nav.getByRole('link')).toHaveCount(3);

        for (const [label, path] of [
            ['Privacy', '/privacy'],
            ['Terms', '/terms'],
            ['Rights', '/rights'],
        ]) {
            const link = nav.getByRole('link', { name: label, exact: true });
            await link.focus();
            await expect(link).toBeFocused();
            await page.keyboard.press('Enter');
            await expect(page).toHaveURL(path);
            const main = page.getByRole('main');
            await expect(main).toHaveCount(1);
            await expect(
                main.getByRole('heading', { name: 'SYNTHETIC ' + label }),
            ).toBeVisible();
            await expect(
                main.getByText('Version: test-1', { exact: false }),
            ).toBeVisible();
            expect(
                await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth <=
                        document.documentElement.clientWidth,
                ),
            ).toBe(true);
        }
    });
}
