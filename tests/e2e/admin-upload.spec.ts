import { expect, test } from '@playwright/test';
import { E2E_ADMIN_EMAIL, getRequiredEnv, loginThroughUi } from './helpers/auth';

const VALID_PDF_BYTES = Buffer.from(
    '%PDF-1.4\n1 0 obj\n<< /Type /Catalog /Pages 2 0 R >>\nendobj\n2 0 obj\n<< /Type /Pages /Kids [] /Count 0 >>\nendobj\ntrailer\n<< /Root 1 0 R >>\n%%EOF\n',
    'utf-8',
);

test('admin validates mismatched file upload and publishes a valid PDF book', async ({ page }) => {
    const adminPassword = getRequiredEnv('E2E_ADMIN_PASSWORD');
    const uniqueSuffix = Date.now();
    const bookTitle = `Playwright Upload Guide ${uniqueSuffix}`;
    const bookSlug = `playwright-upload-guide-${uniqueSuffix}`;

    await loginThroughUi(page, E2E_ADMIN_EMAIL, adminPassword);
    await page.goto('/admin/products/create');

    await page.getByLabel(/Judul E-Book/i).fill(bookTitle);
    await page.getByLabel(/URL Slug/i).fill(bookSlug);
    await page.getByLabel(/Penulis/i).fill('Playwright Author');
    await page.getByLabel(/Harga Resmi/i).fill('125000');
    await page.getByLabel(/Sinopsis/i).fill('Playwright automated product validation and upload verification.');

    // 1. Upload mismatched .txt file while 'pdf' radio is active -> validation must reject it.
    await page.getByLabel(/Berkas Digital Privat/i).setInputFiles({
        name: 'invalid-book.txt',
        mimeType: 'text/plain',
        buffer: Buffer.from('not a pdf document', 'utf-8'),
    });

    await page.getByRole('button', { name: /Terbitkan E-Book/i }).click();
    await expect(page).toHaveURL(/\/admin\/products\/create/);
    await expect(page.getByText(/Format berkas harus sesuai|digital file/i)).toBeVisible();

    // 2. Replace with real PDF file, publish immediately, and verify presence in Admin & Storefront.
    await page.getByLabel(/Berkas Digital Privat/i).setInputFiles({
        name: 'playwright-guide.pdf',
        mimeType: 'application/pdf',
        buffer: VALID_PDF_BYTES,
    });
    await page.getByLabel(/Publikasikan langsung ke etalase toko/i).check();

    await page.getByRole('button', { name: /Terbitkan E-Book/i }).click();
    await expect(page).toHaveURL(/\/admin\/products$/);

    await expect(page.getByRole('heading', { name: bookTitle })).toBeVisible();

    await page.goto(`/products/${bookSlug}`);
    await expect(page.getByRole('heading', { name: bookTitle, level: 1 })).toBeVisible();
});
