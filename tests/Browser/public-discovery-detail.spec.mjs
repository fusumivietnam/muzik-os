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
                page.getByText('SYNTHETIC public citation').first(),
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
        const related = page.getByRole('region', { name: 'Related music' });
        await related
            .getByRole('link', { name: 'SYNTHETIC public release' })
            .click();
        const tracks = page.getByRole('region', { name: 'Tracks' });
        await expect(tracks.locator('p')).toHaveText([
            '1.1 · SYNTHETIC public recording',
            '1.3 · SYNTHETIC public recording',
        ]);
        await tracks.getByRole('link').first().click();
        const credits = page.getByRole('region', { name: 'Credits' });
        await expect(credits.getByText('synthetic_performer')).toBeVisible();
        await expect(credits.getByRole('link')).toHaveCount(1);
        const billing = page.getByRole('region', { name: 'Billing' });
        await billing.getByRole('link', { name: 'SYNTHETIC public —' }).click();
        await expect(
            page.getByText('Alias: SYNTHETIC public alias'),
        ).toBeVisible();
        await expect(related.getByRole('link')).toHaveCount(2);
        await page.goto('/search?q=SYNTHETIC%20public');
        await expect(
            page.getByRole('link', { name: 'SYNTHETIC public recording' }),
        ).toBeVisible();
    });
}

test('bounded concurrent guest discovery requests', async ({ request }) => {
    const paths = [
        '/artists',
        '/releases',
        '/recordings',
        '/search?q=SYNTHETIC%20public',
    ];
    const started = Date.now();
    const responses = await Promise.all(
        paths.map((path) => request.get(path, { timeout: 15000 })),
    );
    for (const response of responses) {
        expect(response.status()).toBe(200);
        expect(await response.text()).toContain('SYNTHETIC public');
    }
    console.log('Concurrent guest smoke elapsed ms:', Date.now() - started);
});

for (const width of [1440, 390, 320]) {
    test(`listening selection and invalidation at ${width}px`, async ({
        page,
    }) => {
        await page.setViewportSize({ width, height: 900 });
        await page.goto('/recordings');
        await page
            .getByRole('link', { name: 'SYNTHETIC public recording' })
            .click();
        await page.getByRole('button', { name: 'Select recording' }).click();
        const panel = page.getByRole('region', { name: 'Selected recording' });
        await expect(
            panel.getByRole('link', { name: 'Open synthetic destination' }),
        ).toHaveAttribute('href', 'https://example.invalid/recording/visual');
        await page
            .getByRole('navigation', { name: 'Main navigation' })
            .getByRole('link', { name: 'Artists' })
            .click();
        await expect(
            panel.getByRole('link', { name: 'SYNTHETIC public recording' }),
        ).toBeVisible();
        await page.goBack();
        await expect(
            panel.getByRole('link', { name: 'Open synthetic destination' }),
        ).toHaveAttribute('href', 'https://example.invalid/recording/visual');
        await page.route('**/recordings/*/listening', (route) =>
            route.fulfill({
                status: 404,
                contentType: 'application/json',
                body: '{"message":"Not found."}',
            }),
        );
        await page
            .getByRole('navigation', { name: 'Main navigation' })
            .getByRole('link', { name: 'Search' })
            .click();
        await expect(panel).toHaveCount(0);
        expect(
            await page.evaluate(() =>
                sessionStorage.getItem('muzik.selected-recording'),
            ),
        ).toBeNull();
        expect(
            await page.evaluate(
                () =>
                    document.documentElement.scrollWidth <=
                    document.documentElement.clientWidth,
            ),
        ).toBe(true);
    });
}
