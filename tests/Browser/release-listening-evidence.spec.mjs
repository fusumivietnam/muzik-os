import { expect, test } from '@playwright/test';

for (const width of [1440, 390, 320]) {
    test(`verified release evidence ${width}`, async ({ page }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/releases');
        await page
            .getByRole('link', { name: 'SYNTHETIC public release' })
            .click();
        const region = page.getByRole('region', {
            name: 'Release listening links',
        });
        const link = region.getByRole('link', {
            name: 'Open synthetic destination',
        });
        await expect(link).toHaveAttribute(
            'href',
            'https://example.invalid/release/visual',
        );
        await link.focus();
        await expect(link).toBeFocused();
        await page.screenshot({
            path: `ui-acceptance/release-positive-${width}.png`,
            fullPage: true,
            animations: 'disabled',
        });
    });
}
