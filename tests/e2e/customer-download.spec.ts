import { expect, test } from '@playwright/test';
import fs from 'node:fs';
import { E2E_CUSTOMER_EMAIL, getRequiredEnv, loginThroughUi } from './helpers/auth';

test('customer downloads purchased PDF from library and tampered signature returns 403', async ({ page }) => {
    const customerPassword = getRequiredEnv('E2E_CUSTOMER_PASSWORD');

    await loginThroughUi(page, E2E_CUSTOMER_EMAIL, customerPassword);
    await page.goto('/dashboard');

    const downloadLink = page.locator('a[href*="/downloads/"]').first();
    await expect(downloadLink).toBeVisible();

    const href = await downloadLink.getAttribute('href');
    expect(href).toBeTruthy();

    // 1. Trigger genuine browser download and verify non-empty PDF payload.
    const [download] = await Promise.all([
        page.waitForEvent('download'),
        downloadLink.click(),
    ]);

    const savedPath = await download.path();
    expect(savedPath).toBeTruthy();

    const fileBuffer = fs.readFileSync(savedPath as string);
    expect(fileBuffer.length).toBeGreaterThan(0);
    expect(fileBuffer.subarray(0, 5).toString('utf-8')).toBe('%PDF-');

    // 2. Tamper query signature on the signed route and confirm HTTP 403 denial.
    const parsed = new URL(href as string, page.url());
    parsed.searchParams.set('signature', '0'.repeat(64));

    const tamperedResponse = await page.request.get(parsed.toString());
    expect(tamperedResponse.status()).toBe(403);
});
