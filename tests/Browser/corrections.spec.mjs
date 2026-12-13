import { expect, test } from '@playwright/test';

for (const width of [1440, 390, 320]) {
    for (const theme of ['light', 'dark']) {
        test('correction workflow ' + width + ' ' + theme, async ({ page }) => {
            await page.setViewportSize({ width, height: 900 });
            await page.emulateMedia({ colorScheme: theme });
            await page.addInitScript(() => {
                localStorage.setItem('appearance', 'system');
            });
            await page.goto('/artists');
            await page
                .getByRole('link', { name: 'SYNTHETIC public —' })
                .click();
            const base = page.url();
            await page
                .getByRole('link', { name: 'Suggest a correction' })
                .click();
            await expect(
                page.getByRole('heading', { name: 'Suggest a correction' }),
            ).toBeVisible();
            const proposal = 'SYNTHETIC correction ' + width + ' ' + theme;
            const missingCsrf = await page.evaluate(async (url) => {
                const response = await fetch(url, {
                    method: 'POST',
                    headers: {
                        Accept: 'application/json',
                        'Content-Type': 'application/json',
                    },
                    body: '{}',
                    credentials: 'omit',
                });
                return response.status;
            }, base + '/corrections');
            expect(missingCsrf).toBe(419);
            await page.getByLabel('Proposed value').fill(proposal);
            await page
                .getByLabel('Explanation', { exact: true })
                .fill('SYNTHETIC — ' + 'Nội dung kiểm tra dài '.repeat(30));
            await page
                .getByLabel('Evidence reference (optional)')
                .fill('https://example.invalid/' + 'synthetic'.repeat(40));
            await page.getByLabel('Proposed value').focus();
            await expect(page.getByLabel('Proposed value')).toBeFocused();
            expect(
                await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth <=
                        window.innerWidth,
                ),
            ).toBe(true);
            await page.screenshot({
                path:
                    'correction-acceptance/form-' +
                    width +
                    '-' +
                    theme +
                    '.png',
                fullPage: true,
                animations: 'disabled',
            });
            const submitted = page.waitForResponse(
                (response) =>
                    response.url() === base + '/corrections' &&
                    response.request().method() === 'POST',
            );
            await page
                .getByRole('button', { name: 'Submit correction' })
                .click();
            expect((await submitted).status()).toBe(303);
            await expect(page).toHaveURL(base);
            await expect(
                page.getByRole('status').filter({
                    hasText: 'Correction received',
                }),
            ).toBeVisible();
            await expect(page.getByText(proposal, { exact: true })).toHaveCount(
                0,
            );
            await page.goto('/login');
            await page
                .getByLabel('Email address')
                .fill('visual-owner@example.invalid');
            await page.locator('#password').fill('synthetic-visual-ci-only');
            await page
                .getByRole('button', { name: 'Log in', exact: true })
                .click();
            await expect(page).not.toHaveURL(/\/login$/);
            await page.goto('/admin/corrections');
            await expect(
                page.getByRole('heading', { name: 'Corrections', exact: true }),
            ).toBeVisible();
            await page.screenshot({
                path:
                    'correction-acceptance/queue-' +
                    width +
                    '-' +
                    theme +
                    '.png',
                fullPage: true,
                animations: 'disabled',
            });
            await page
                .getByRole('region', { name: 'Correction proposals' })
                .getByRole('link')
                .first()
                .click();
            await expect(
                page.getByText(proposal, { exact: true }),
            ).toBeVisible();
            await expect(
                page.getByRole('button', { name: 'Accept proposal' }),
            ).toBeDisabled();
            await page
                .getByLabel('Decision reason')
                .fill('Synthetic review only');
            expect(
                await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth <=
                        window.innerWidth,
                ),
            ).toBe(true);
            await page.screenshot({
                path:
                    'correction-acceptance/review-' +
                    width +
                    '-' +
                    theme +
                    '.png',
                fullPage: true,
                animations: 'disabled',
            });
            const decision = page.waitForResponse(
                (response) =>
                    response.url().endsWith('/decision') &&
                    response.request().method() === 'POST',
            );
            await page.getByRole('button', { name: 'Accept proposal' }).click();
            expect((await decision).status()).toBe(303);
            await expect(
                page.getByRole('heading', { name: 'Recorded decision' }),
            ).toBeVisible();
        });
    }
}
