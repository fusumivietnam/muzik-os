import { defineConfig } from '@playwright/test';

export default defineConfig({
    testDir: './tests/Browser',
    workers: 1,
    retries: 0,
    forbidOnly: true,
    timeout: 45_000,
    reporter: 'list',
    snapshotPathTemplate: '{testDir}/baselines/{arg}{ext}',
    expect: {
        toHaveScreenshot: {
            animations: 'disabled',
            caret: 'hide',
            scale: 'css',
            maxDiffPixels: 0,
            threshold: 0,
        },
    },
    use: {
        browserName: 'chromium',
        baseURL: 'http://127.0.0.1:8000',
        locale: 'en-US',
        timezoneId: 'UTC',
        deviceScaleFactor: 1,
        reducedMotion: 'reduce',
        trace: 'off',
        video: 'off',
        screenshot: 'off',
    },
    webServer: {
        command: 'php artisan serve --host=127.0.0.1 --port=8000 --no-reload',
        url: 'http://127.0.0.1:8000/up',
        reuseExistingServer: false,
        timeout: 30_000,
    },
});
