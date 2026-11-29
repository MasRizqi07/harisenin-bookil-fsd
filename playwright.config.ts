import { defineConfig, devices } from '@playwright/test';

const baseURL = process.env.PLAYWRIGHT_BASE_URL ?? 'http://127.0.0.1:8000';
const parsedUrl = new URL(baseURL);
const host = parsedUrl.hostname || '127.0.0.1';
const port = parsedUrl.port || (parsedUrl.protocol === 'https:' ? '443' : '80');
const skipWebServer = process.env.PLAYWRIGHT_SKIP_WEBSERVER === '1';

export default defineConfig({
    testDir: './tests/e2e',
    fullyParallel: false,
    workers: 1,
    retries: process.env.CI ? 1 : 0,
    reporter: process.env.CI ? [['list'], ['github']] : 'list',
    use: {
        baseURL,
        trace: 'on-first-retry',
        acceptDownloads: true,
    },
    projects: [
        {
            name: 'chromium',
            use: { ...devices['Desktop Chrome'] },
        },
    ],
    webServer: skipWebServer
        ? undefined
        : {
              command: `php artisan serve --host=${host} --port=${port}`,
              url: `${baseURL}/up`,
              reuseExistingServer: !process.env.CI,
              timeout: 60_000,
          },
});
