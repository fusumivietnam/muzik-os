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
        await page.keyboard.press('Tab');
        await expect(
            page.getByRole('link', { name: 'Skip to content' }),
        ).toBeFocused();
        const light = page.getByRole('button', { name: 'Light', exact: true });
        await light.click();
        if (
            (await page.evaluate(() => localStorage.getItem('appearance'))) !==
            'light'
        ) {
            const diagnostic = await light.evaluate((button) => {
                const keys = Object.keys(button);
                const propsKey = keys.find((key) => key.startsWith('__reactProps
        expect(runtimeErrors, 'Public page runtime errors').toEqual([]);
        await expect(light).toBeFocused();
        await expect
            .poll(() => page.evaluate(() => localStorage.getItem('appearance')))
            .toBe('light');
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
));
                const root = document.getElementById('app');

                return {
                    connected: button.isConnected,
                    focused: document.activeElement === button,
                    reactEventHandler: propsKey
                        ? typeof button[propsKey]?.onClick
                        : 'missing',
                    reactRoot: root
                        ? Object.keys(root).some((key) => key.startsWith('__reactContainer
        expect(runtimeErrors, 'Public page runtime errors').toEqual([]);
        await expect(light).toBeFocused();
        await expect
            .poll(() => page.evaluate(() => localStorage.getItem('appearance')))
            .toBe('light');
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
))
                        : false,
                    storedAppearance: localStorage.getItem('appearance'),
                    documentClass: document.documentElement.className,
                    readyState: document.readyState,
                };
            });
            console.log(
                'Public appearance diagnostic:',
                JSON.stringify(diagnostic),
            );
        }
        expect(runtimeErrors, 'Public page runtime errors').toEqual([]);
        await expect(light).toBeFocused();
        await expect
            .poll(() => page.evaluate(() => localStorage.getItem('appearance')))
            .toBe('light');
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
