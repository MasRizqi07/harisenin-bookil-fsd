import { expect, Page } from '@playwright/test';

export const E2E_ADMIN_EMAIL = 'e2e-admin@bookil.test';
export const E2E_CUSTOMER_EMAIL = 'e2e-customer@bookil.test';

export function getRequiredEnv(key: string): string {
    const value = process.env[key];
    if (!value) {
        throw new Error(`Missing required E2E environment variable: ${key}`);
    }
    return value;
}

export async function loginThroughUi(page: Page, email: string, password: string): Promise<void> {
    await page.goto('/login');
    await page.getByLabel('Alamat Email').fill(email);
    await page.getByLabel('Kata Sandi', { exact: true }).fill(password);
    await page.getByRole('button', { name: /Masuk ke Bookil/i }).click();
    await expect(page).not.toHaveURL(/\/login$/);
}
