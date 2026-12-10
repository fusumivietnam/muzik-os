import { expect, test } from '@playwright/test';

for (const width of [1440, 390, 320]) {
    for (const theme of ['light', 'dark', 'system', 'system-light']) {
        test(`listening UI evidence ${width} ${theme}`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await page.emulateMedia({
                colorScheme: theme === 'system-light' ? 'light' : 'dark',
            });
            await page.goto('/recordings');
            await page
                .getByRole('button', {
                    name:
                        theme === 'system-light'
                            ? 'System'
                            : theme[0].toUpperCase() + theme.slice(1),
                    exact: true,
                })
                .click();
            await expect(page.locator('html')).toHaveClass(
                theme === 'light' || theme === 'system-light'
                    ? /^(?!.*\bdark\b).*$/
                    : /\bdark\b/,
            );
            await page
                .getByRole('link', { name: 'SYNTHETIC public recording' })
                .click();
            await expect(page).toHaveURL(/\/recordings\/\d+$/);
            const select = page.getByRole('button', {
                name: 'Select recording',
            });
            await select.focus();
            await expect(select).toBeFocused();
            await page.keyboard.press('Enter');
            const panel = page.getByRole('region', {
                name: 'Selected recording',
            });
            const destination = panel.getByRole('link', {
                name: 'Open synthetic destination',
            });
            await expect(destination).toHaveAttribute(
                'href',
                'https://example.invalid/recording/visual',
            );
            await destination.focus();
            await expect(destination).toBeFocused();
            expect(
                await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth <=
                        document.documentElement.clientWidth,
                ),
            ).toBe(true);
            await page.screenshot({
                path: `ui-acceptance/recording-${width}-${theme}.png`,
                fullPage: true,
                animations: 'disabled',
            });
            const clear = panel.getByRole('button', {
                name: 'Clear selection',
            });
            await clear.focus();
            await page.keyboard.press('Enter');
            await expect(panel).toHaveCount(0);
            await page.goto('/releases');
            await page
                .getByRole('link', { name: 'SYNTHETIC public release' })
                .click();
            await expect(
                page.getByRole('region', { name: 'Release listening links' }),
            ).toContainText('No verified listening links available.');
            await page.screenshot({
                path: `ui-acceptance/release-${width}-${theme}.png`,
                fullPage: true,
                animations: 'disabled',
            });
        });
    }

    for (const theme of ['light', 'dark']) {
        test(`listening admin form evidence ${width} ${theme}`, async ({
            page,
        }) => {
            await page.setViewportSize({ width, height: 900 });
            await page.emulateMedia({ colorScheme: theme });
            await page.addInitScript(() => {
                localStorage.setItem('appearance', 'system');
            });
            await page.goto('/login');
            await page
                .getByLabel('Email address')
                .fill('visual-owner@example.invalid');
            await page.locator('#password').fill('synthetic-visual-ci-only');
            await page
                .getByRole('button', { name: 'Log in', exact: true })
                .click();
            await expect(page).not.toHaveURL(/\/login$/);
            await page.goto('/admin/catalog/recordings');
            await page
                .getByRole('link')
                .filter({ hasText: 'SYNTHETIC — Recording' })
                .first()
                .click();
            await page.getByRole('button', { name: 'View sources' }).click();
            const dialog = page.getByRole('dialog');
            await expect(dialog).toBeVisible();
            await dialog
                .getByLabel('Assertion type')
                .selectOption('listening_links');
            await dialog.getByLabel('Approved provider code').fill('synthetic');
            await dialog.getByLabel('Provider target ID').fill('visual');
            await dialog
                .getByLabel('Canonical HTTPS URL')
                .fill('https://example.invalid/recording/visual');
            await dialog
                .getByRole('button', { name: 'Add destination' })
                .click();
            await expect(
                dialog.getByLabel('Approved provider code'),
            ).toHaveCount(2);
            await dialog
                .getByRole('button', { name: 'Remove destination' })
                .last()
                .click();
            await expect(
                dialog.getByLabel('Approved provider code'),
            ).toHaveCount(1);
            await page.screenshot({
                path: `ui-acceptance/admin-${width}-${theme}.png`,
                animations: 'disabled',
            });
            await page.keyboard.press('Escape');
            await expect(dialog).toHaveCount(0);
            await expect(
                page.getByRole('button', { name: 'View sources' }),
            ).toBeFocused();
            await expect(page.locator('html')).toHaveClass(
                theme === 'dark' ? /\bdark\b/ : /^(?!.*\bdark\b).*$/,
            );
        });
    }
}
