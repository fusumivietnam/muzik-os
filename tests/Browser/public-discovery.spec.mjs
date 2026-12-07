import { expect, test } from '@playwright/test';

for (const width of [1440, 390, 320]) {
    test(`public discovery navigation and appearance at ${width}px`, async ({
        page,
    }) => {
        const runtimeErrors = [];
        page.on('pageerror', (error) => runtimeErrors.push(error.message));
        await page.setViewportSize({ width, height: 900 });
        await page.emulateMedia({ colorScheme: 'dark' });
        await page.goto('/');
        await expect
            .poll(() => page.evaluate(() => localStorage.getItem('appearance')))
            .toBe('system');
        await expect(
            page.getByRole('heading', { name: 'Discover music' }),
        ).toBeVisible();
        const header = page.getByRole('banner');
        const headerBeforeFocus = await header.boundingBox();
        expect(headerBeforeFocus).not.toBeNull();
        await page.keyboard.press('Tab');
        await expect(
            page.getByRole('link', { name: 'Skip to content' }),
        ).toBeFocused();
        expect(await header.boundingBox()).toEqual(headerBeforeFocus);
        const light = page.getByRole('button', { name: 'Light', exact: true });
        const events = [];
        await page.exposeFunction('recordAppearanceClick', (stage) => {
            events.push(stage);
        });
        await light.evaluate((button) => {
            document.addEventListener(
                'click',
                (event) => {
                    if (event.composedPath().includes(button)) {
                        void window.recordAppearanceClick('document capture');
                    }
                },
                true,
            );
            button.addEventListener('click', () => {
                void window.recordAppearanceClick('button target');
            });
            document.addEventListener('click', (event) => {
                if (event.composedPath().includes(button)) {
                    void window.recordAppearanceClick('document bubble');
                }
            });
        });
        await light.click();
        try {
            expect(runtimeErrors, 'Public page runtime errors').toEqual([]);
            await expect(light).toBeFocused();
            await expect
                .poll(() =>
                    page.evaluate(() => localStorage.getItem('appearance')),
                )
                .toBe('light');
        } catch (error) {
            const diagnostic = await light.evaluate(async (button) => {
                const propsKey = Object.keys(button).find((key) =>
                    key.startsWith('__reactProps$'),
                );
                const handler = propsKey && button[propsKey]?.onClick;
                const before = localStorage.getItem('appearance');
                button.click();
                const afterNativeClick = localStorage.getItem('appearance');
                if (typeof handler === 'function') {
                    await handler();
                }

                return {
                    before,
                    afterNativeClick,
                    afterHandler: localStorage.getItem('appearance'),
                    documentClass: document.documentElement.className,
                };
            });
            console.log(
                'Public appearance failure:',
                JSON.stringify({ events, diagnostic, runtimeErrors }),
            );
            throw error;
        }
        await expect(page.locator('html')).not.toHaveClass(/\bdark\b/);
        await page.getByRole('button', { name: 'Dark', exact: true }).click();
        await expect(page.locator('html')).toHaveClass(/\bdark\b/);
        await page.getByRole('button', { name: 'System', exact: true }).click();
        await expect(page.locator('html')).toHaveClass(/\bdark\b/);
        const query = page.getByLabel('Search music');
        await query.fill('SYNTHETIC nonexistent result');
        await query.press('Enter');
        await expect(page.getByText('No results found.')).toBeVisible();
        for (const name of ['Artists', 'Releases', 'Recordings']) {
            await page
                .getByRole('navigation', { name: 'Main navigation' })
                .getByRole('link', { name, exact: true })
                .click();
            await expect(
                page.getByRole('heading', { name, exact: true }),
            ).toBeVisible();
            await expect(page.getByText('No results found.')).toBeVisible();
            expect(
                await page.evaluate(
                    () =>
                        document.documentElement.scrollWidth <=
                        document.documentElement.clientWidth,
                ),
            ).toBe(true);
        }
        const response = await page.goto('/artists/124');
        expect(response?.status()).toBe(404);
    });
}
