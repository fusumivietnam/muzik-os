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

test('bounded concurrent guest discovery requests', async ({
    page,
    request,
}) => {
    await page.goto('/recordings');
    const detail = await page
        .getByRole('link', { name: 'SYNTHETIC public recording' })
        .getAttribute('href');
    expect(detail).toMatch(/^(?:http:\/\/127\.0\.0\.1:8000)?\/recordings\/\d+$/);
    const detailPath = new URL(detail, 'http://127.0.0.1:8000').pathname;
    const paths = [
        '/search?q=SYNTHETIC%20public',
        '/search?q=SYNTHETIC%20public',
        '/search?q=SYNTHETIC%20public',
        '/search?q=SYNTHETIC%20public',
        detailPath,
        detailPath,
        detailPath,
        '/artists',
        '/releases',
        '/',
    ];

    // Thirty measured requests, one local guest cohort, no throttle bypass.
    // CI smoke is intentionally not a VPS throughput or latency acceptance test.
    for (const concurrency of [1, 5, 10]) {
        const durations = [];
        const started = performance.now();
        for (let offset = 0; offset < paths.length; offset += concurrency) {
            await Promise.all(
                paths.slice(offset, offset + concurrency).map(async (path) => {
                    const before = performance.now();
                    const response = await request.get(path, {
                        timeout: 15000,
                        maxRedirects: 0,
                    });
                    expect(response.status()).toBe(200);
                    if (path !== '/') {
                        expect(await response.text()).toContain(
                            'SYNTHETIC public',
                        );
                    }
                    durations.push(performance.now() - before);
                    await response.dispose();
                }),
            );
        }
        durations.sort((left, right) => left - right);
        const percentile = (fraction) =>
            Math.round(durations[Math.ceil(fraction * durations.length) - 1]);
        console.log(
            JSON.stringify({
                workload: 'synthetic CI smoke',
                concurrency,
                requests: durations.length,
                elapsedMs: Math.round(performance.now() - started),
                p50Ms: percentile(0.5),
                p95Ms: percentile(0.95),
                p99Ms: percentile(0.99),
            }),
        );
    }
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

test('listening selection and invalidation rejects a late response', async ({
    page,
}) => {
    await page.goto('/recordings');
    await page
        .getByRole('link', { name: 'SYNTHETIC public recording' })
        .click();
    await expect(page).toHaveURL(/\/recordings\/\d+$/);
    const recordingId = Number(page.url().split('/').at(-1));
    await page.evaluate(() => {
        const original = window.fetch.bind(window);
        window.fetch = (input, init) =>
            typeof input === 'string' && input.endsWith('/listening')
                ? original(input, { ...init, signal: undefined })
                : original(input, init);
    });
    let release;
    const held = new Promise((resolve) => {
        release = resolve;
    });
    const oldUrl = `**/recordings/${recordingId}/listening`;
    const pending = page.waitForRequest(oldUrl);
    await page.route(oldUrl, async (route) => {
        await held;
        await route.fulfill({
            json: {
                id: recordingId,
                title: 'Old synthetic selection',
                artists: [],
                releases: [],
                links: [
                    {
                        provider: 'synthetic',
                        url: 'https://example.invalid/recording/old',
                    },
                ],
            },
        });
    });
    const newId = recordingId + 100000;
    await page.route(`**/recordings/${newId}/listening`, (route) =>
        route.fulfill({
            json: {
                id: newId,
                title: 'New synthetic selection',
                artists: [],
                releases: [],
                links: [],
            },
        }),
    );
    const selected = page.getByRole('region', { name: 'Selected recording' });
    try {
        await page.getByRole('button', { name: 'Select recording' }).click();
        await pending;
        await page.evaluate((id) => {
            sessionStorage.setItem('muzik.selected-recording', String(id));
            window.dispatchEvent(
                new CustomEvent('muzik:selection', { detail: id }),
            );
        }, newId);
        await expect(
            selected.getByText('New synthetic selection'),
        ).toBeVisible();
        const late = page.waitForResponse((response) =>
            response.url().endsWith(`/recordings/${recordingId}/listening`),
        );
        release();
        await (await late).finished();
        await expect(
            selected.getByText('No verified listening links available.'),
        ).toBeVisible();
        await expect(selected.getByText('Old synthetic selection')).toHaveCount(
            0,
        );
        await expect(
            selected.getByRole('link', { name: 'Open synthetic destination' }),
        ).toHaveCount(0);
    } finally {
        release();
    }
    await selected.getByRole('button', { name: 'Clear selection' }).click();
    await expect(selected).toHaveCount(0);
});

test('listening selection and invalidation rechecks history and retries', async ({
    page,
}) => {
    await page.goto('/recordings');
    await page
        .getByRole('link', { name: 'SYNTHETIC public recording' })
        .click();
    await page.getByRole('button', { name: 'Select recording' }).click();
    const panel = page.getByRole('region', { name: 'Selected recording' });
    const link = panel.getByRole('link', {
        name: 'Open synthetic destination',
    });
    await expect(link).toBeVisible();
    await page
        .getByRole('navigation', { name: 'Main navigation' })
        .getByRole('link', { name: 'Artists' })
        .click();
    await expect(page).toHaveURL(/\/artists$/);
    await expect(link).toBeVisible();
    const endpoint = '**/recordings/*/listening';
    await page.route(endpoint, (route) =>
        route.fulfill({ status: 503, json: { message: 'Unavailable' } }),
    );
    await page.goBack();
    await expect(page).toHaveURL(/\/recordings\/\d+$/);
    await expect(
        panel.getByText('Listening availability could not be checked.'),
    ).toBeVisible();
    await expect(link).toHaveCount(0);
    await page.unroute(endpoint);
    await panel.getByRole('button', { name: 'Retry' }).click();
    await expect(link).toBeVisible();
    await page
        .getByRole('navigation', { name: 'Main navigation' })
        .getByRole('link', { name: 'Artists' })
        .click();
    await expect(page).toHaveURL(/\/artists$/);
    await expect(link).toBeVisible();
    await page.route(endpoint, (route) =>
        route.fulfill({ status: 404, json: { message: 'Not found.' } }),
    );
    await page.goBack();
    await expect(page).toHaveURL(/\/recordings\/\d+$/);
    await expect(
        page.getByRole('heading', { name: 'SYNTHETIC public recording' }),
    ).toBeVisible();
    await expect(panel).toHaveCount(0);
    expect(
        await page.evaluate(() =>
            sessionStorage.getItem('muzik.selected-recording'),
        ),
    ).toBeNull();
});
