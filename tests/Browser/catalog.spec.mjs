import { expect, test } from '@playwright/test';

for (const width of [1440, 390, 320]) {
    for (const theme of ['light', 'dark']) {
        test(`catalog workspace ${width} ${theme}`, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await page.emulateMedia({ colorScheme: theme });
            await page.addInitScript(() => {
                localStorage.setItem('appearance', 'system');
            });
            await page.goto('/login');
            await page
                .getByLabel('Email address')
                .fill(`visual-${width}-${theme}@example.invalid`);
            await page.locator('#password').fill('synthetic-visual-ci-only');
            await page
                .getByRole('button', { name: 'Log in', exact: true })
                .click();
            await expect(page).not.toHaveURL(/\/login$/);
            await page.goto('/admin/catalog/artists');
            await expect(
                page.getByRole('heading', { name: 'Catalog', exact: true }),
            ).toBeVisible();
            await expect(
                page.getByText('SYNTHETIC — Nghệ sĩ trùng tên', {
                    exact: true,
                }),
            ).toHaveCount(2);
            await expect
                .soft(page)
                .toHaveScreenshot(`index-${width}-${theme}.png`, {
                    fullPage: true,
                });
            const artist = page
                .getByRole('link')
                .filter({ hasText: 'SYNTHETIC — Nghệ sĩ trùng tên' })
                .first();
            await artist.click();
            await expect(
                page.getByRole('heading', {
                    name: 'SYNTHETIC — Nghệ sĩ trùng tên',
                    exact: true,
                }),
            ).toBeVisible();
            await expect
                .soft(page)
                .toHaveScreenshot(`artist-${width}-${theme}.png`, {
                    fullPage: true,
                });
            const edit = page.getByRole('button', {
                name: 'Edit',
                exact: true,
            });
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await edit.click();
            await expect(page.getByRole('dialog')).toBeVisible();
            await expect
                .soft(page)
                .toHaveScreenshot(`edit-${width}-${theme}.png`);
            await page.keyboard.press('Escape');
            await expect(page.getByRole('dialog')).toHaveCount(0);
            await expect(edit).toBeFocused();
            await expect
                .soft(page)
                .toHaveScreenshot(`focus-${width}-${theme}.png`);

            for (const [type, name] of [
                ['releases', 'SYNTHETIC — Release'],
                ['recordings', 'SYNTHETIC — Recording'],
            ]) {
                await page.goto('/admin/catalog/' + type);
                await page
                    .getByRole('link')
                    .filter({ hasText: name })
                    .first()
                    .click();
                await expect(
                    page.getByRole('heading', { name, exact: true }),
                ).toBeVisible();
                await expect(page.getByRole('dialog')).toHaveCount(0);
                await expect(
                    page.getByText('SYNTHETIC — Nghệ sĩ trùng tên', {
                        exact: false,
                    }),
                ).toBeVisible();
                await expect
                    .soft(page)
                    .toHaveScreenshot(`${type}-${width}-${theme}.png`, {
                        fullPage: true,
                    });
                if (type === 'releases') {
                    await page
                        .getByRole('button', {
                            name: 'Edit tracks',
                            exact: true,
                        })
                        .click();
                    await expect(page.getByRole('dialog')).toBeVisible();
                    await expect
                        .soft(page)
                        .toHaveScreenshot(`track-order-${width}-${theme}.png`);
                    await page.keyboard.press('Escape');
                    await expect(page.getByRole('dialog')).toHaveCount(0);
                }
                await page
                    .getByRole('button', { name: 'View sources', exact: true })
                    .click();
                await expect(page.getByRole('dialog')).toBeVisible();
                await expect
                    .soft(page)
                    .toHaveScreenshot(`sources-${type}-${width}-${theme}.png`);
                await page.keyboard.press('Escape');
                await expect(page.getByRole('dialog')).toHaveCount(0);
            }
            await expect(page.locator('html')).toHaveClass(
                theme === 'dark' ? /\bdark\b/ : /^(?!.*\bdark\b).*$/,
            );
        });
    }
}
