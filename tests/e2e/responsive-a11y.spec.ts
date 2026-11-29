import { expect, Page, test } from '@playwright/test';
import { E2E_CUSTOMER_EMAIL, getRequiredEnv, loginThroughUi } from './helpers/auth';

const VIEWPORT_WIDTHS = [320, 390, 768, 1024, 1280, 1536] as const;

const PUBLIC_ROUTES = [
    '/',
    '/products/e2e-systems-guide',
    '/faq',
    '/terms',
    '/privacy',
    '/refund-policy',
    '/login',
    '/register',
    '/forgot-password',
] as const;

const CUSTOMER_ROUTES = [
    '/dashboard',
    '/orders/BK-E2E-PAID-0001',
    '/profile',
] as const;

interface DomAuditIssues {
    overflow: { scrollWidth: number; innerWidth: number; offenders: string[] } | null;
    imagesWithoutAlt: string[];
    unlabeledControls: string[];
}

async function auditCurrentPage(page: Page): Promise<DomAuditIssues> {
    return page.evaluate(() => {
        const isVisible = (el: Element): boolean => {
            const style = window.getComputedStyle(el);
            if (style.display === 'none' || style.visibility === 'hidden') {
                return false;
            }
            const rect = el.getBoundingClientRect();
            return rect.width > 0 && rect.height > 0;
        };

        const scrollWidth = document.documentElement.scrollWidth;
        const innerWidth = window.innerWidth;
        const offenders: string[] = [];
        if (scrollWidth > innerWidth) {
            document.querySelectorAll('*').forEach((el) => {
                const r = el.getBoundingClientRect();
                if (r.right > innerWidth + 1 && offenders.length < 8) {
                    const cls = typeof el.className === 'string' ? el.className.slice(0, 60) : '';
                    offenders.push(`${el.tagName.toLowerCase()}[right=${Math.round(r.right)},w=${Math.round(r.width)}].${cls}`);
                }
            });
        }
        const overflow = scrollWidth > innerWidth ? { scrollWidth, innerWidth, offenders } : null;

        const imagesWithoutAlt: string[] = [];
        document.querySelectorAll('img').forEach((img) => {
            if (!isVisible(img)) {
                return;
            }
            const alt = img.getAttribute('alt');
            if (alt === null || alt.trim() === '') {
                imagesWithoutAlt.push(img.getAttribute('src') ?? '<img-no-src>');
            }
        });

        const unlabeledControls: string[] = [];
        document.querySelectorAll('input:not([type="hidden"]), select, textarea').forEach((ctrl) => {
            if (!isVisible(ctrl)) {
                return;
            }
            const ariaLabel = ctrl.getAttribute('aria-label')?.trim() ?? '';
            const labelledBy = ctrl.getAttribute('aria-labelledby')?.trim() ?? '';
            const title = ctrl.getAttribute('title')?.trim() ?? '';
            const inputEl = ctrl as HTMLInputElement;
            const labels = inputEl.labels ? Array.from(inputEl.labels) : [];
            const hasLabelText = labels.some((lbl) => (lbl.innerText ?? '').trim().length > 0);
            const hasWrappingLabel = Boolean(ctrl.closest('label') && (ctrl.closest('label')?.innerText ?? '').trim().length > 0);

            if (!ariaLabel && !labelledBy && !title && !hasLabelText && !hasWrappingLabel) {
                const tag = ctrl.tagName.toLowerCase();
                const type = ctrl.getAttribute('type') ?? '';
                const placeholder = ctrl.getAttribute('placeholder') ?? '';
                unlabeledControls.push(`${tag}[type=${type},placeholder=${placeholder}]`);
            }
        });

        return { overflow, imagesWithoutAlt, unlabeledControls };
    });
}

test('public routes satisfy responsive width, image alt, and accessible control names across all viewports', async ({ page }) => {
    for (const width of VIEWPORT_WIDTHS) {
        await page.setViewportSize({ width, height: 900 });
        for (const route of PUBLIC_ROUTES) {
            await page.goto(route);
            const audit = await auditCurrentPage(page);
            expect(audit.overflow, `Horizontal overflow at ${route} (${width}px)`).toBeNull();
            expect(audit.imagesWithoutAlt, `Missing img[alt] at ${route} (${width}px)`).toEqual([]);
            expect(audit.unlabeledControls, `Unlabeled controls at ${route} (${width}px)`).toEqual([]);
        }
    }
});

test('customer routes satisfy responsive width, image alt, and accessible control names across all viewports', async ({ page }) => {
    const customerPassword = getRequiredEnv('E2E_CUSTOMER_PASSWORD');
    await loginThroughUi(page, E2E_CUSTOMER_EMAIL, customerPassword);

    for (const width of VIEWPORT_WIDTHS) {
        await page.setViewportSize({ width, height: 900 });
        for (const route of CUSTOMER_ROUTES) {
            await page.goto(route);
            const audit = await auditCurrentPage(page);
            expect(audit.overflow, `Horizontal overflow at ${route} (${width}px)`).toBeNull();
            expect(audit.imagesWithoutAlt, `Missing img[alt] at ${route} (${width}px)`).toEqual([]);
            expect(audit.unlabeledControls, `Unlabeled controls at ${route} (${width}px)`).toEqual([]);
        }
    }
});
