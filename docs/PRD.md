# Product Requirements Document (PRD) — Bookil

**Document Scope:** Platform Requirements & Implemented Baseline Specification  
**Audience:** Engineering, QA, Technical Reviewers, Product Owner  

> See [READINESS.md](READINESS.md) for current verification scope and [CONTENT_TO_CONFIRM.md](CONTENT_TO_CONFIRM.md) for copy and commercial items requiring owner confirmation before launch.

---

## 1. Product Overview & Scope

Bookil is a digital e-book storefront enabling curated book discovery, authenticated email-verified checkout via Midtrans Snap, and time-limited signed digital delivery stored on a private disk.

### Core Domain Rules (Implemented in Code)
1. **Private Storage Separation:** Digital book files live on a non-public disk (`config('filesystems.private_disk')`, mapped to `local` in dev/test and private S3/Cloudflare R2 in staging/production), separate from public cover images (`public` disk).
2. **Backend Price Calculation:** Order totals are computed solely on the server inside `CreateOrderAction` using `bcadd(..., 2)` while holding database row locks (`lockForUpdate()`) on published products. Client-submitted amounts are not used.
3. **Gateway Verification:** Incoming Midtrans webhooks (`POST /webhooks/midtrans`) and manual reconciliations (`bookil:reconcile`) verify HMAC SHA-512 signatures (`hash_equals`), verify transaction status against Midtrans's status API, compare amounts with `bccomp`, and deduplicate notifications in `webhook_notifications`.
4. **Entitlement Window:** Paid orders trigger `GenerateDownloadTokensForPaidOrder`, creating a `download_tokens` entitlement record per item with a default limit of **5 downloads** and **30 days** validity from fulfillment (`now()->addDays(30)`).

---

## 2. User Roles

| Role (`UserRole`) | Access & Responsibilities |
| --- | --- |
| Guest | Browse published catalog (`/`), inspect product detail pages and sample previews (`/products/{slug}`), read legal/FAQ pages, register/log in |
| Customer (`customer`) | Requires email verification (`verified`) to place orders (`/checkout`), pay via Midtrans Snap (`/orders/{order_number}`), download entitled items (`/dashboard`, `/library`, `/downloads/{orderItem}`), manage profile (`/profile`) |
| Administrator (`admin`) | Protected by `EnsureUserIsAdmin` (`admin` middleware): manage categories (`/admin/categories`), products and private files (`/admin/products`), inspect orders & raw gateway payloads (`/admin/orders`), extend customer entitlements with audit notes (`POST /admin/order-items/{orderItem}/entitlement`), view summary metrics (`/admin/dashboard`) and export sales CSV |

---

## 3. Functional Requirements Summary

| ID | Capability | Key Code & Routes |
| --- | --- | --- |
| FR-01 | Public catalog, category filtering, price sorting, case-insensitive search, pagination | `ProductCatalogController::index`, `GET /` |
| FR-02 | Product detail page, unpublished draft 404 gate, table-of-contents preview modal, related products | `ProductCatalogController::show`, `GET /products/{product:slug}` |
| FR-03 | Session auth, password reset, email verification, unverified checkout denial (`403`) | `routes/auth.php`, `routes/web.php` (`verified` middleware) |
| FR-04 | Single-item checkout with `lockForUpdate()`, `bcadd`, rate limit (`throttle:10,1`), Midtrans Snap token generation | `CheckoutController::store`, `CreateOrderAction`, `MidtransSnapService` |
| FR-05 | Idempotent Midtrans webhook settlement, payment state persistence, reversal/refund revocation | `PaymentWebhookController`, `ProcessPaymentWebhookAction` |
| FR-06 | Signed temporary download URL generation (15-min route expiry) and row-locked quota/expiry decrement + audit log | `CustomerDashboardController`, `CustomerOrderController`, `DownloadController`, `GenerateSecureDownloadAction`, `AuditRejectedDownload` |
| FR-07 | Commit-safe queued order confirmation emails linking to authenticated order page | `OrderPaidEvent`, `SendOrderReceipt`, `OrderReceipt` |
| FR-08 | Admin sales dashboard, UTF-8 BOM streaming CSV export, product/category CRUD with `restrictOnDelete` constraints | `AdminDashboardController`, `AdminProductController`, `AdminCategoryController` |
| FR-09 | Admin entitlement extension (adding quota/days with mandatory reason preserved in `entitlement_extensions`) | `AdminEntitlementController`, `ExtendEntitlementAction` |
| FR-10 | CLI preflight validation and manual payment reconciliation | `BookilPreflightCommand` (`bookil:preflight`), `BookilReconcileCommand` (`bookil:reconcile`) |

---

## 4. Non-Functional & Compliance Notes

- **Concurrency & Decimal Safety:** Fixed-point `bcmath` arithmetic + `lockForUpdate()` inside `DB::transaction()`. PostgreSQL contention verified via two-connection lock test (`tests/Migrations/PostgresRowLockTest.php`).
- **Retention Pruning:** Scheduled daily `model:prune` (`routes/console.php`) removes `DownloadAttempt` rows older than 90 days and `WebhookNotification` rows older than 180 days; primary financial and entitlement-extension tables are not pruned (`tests/Feature/DownloadAuditRetentionTest.php`).
- **Response Headers:** `SecurityHeaders` attaches `X-Content-Type-Options`, `X-Frame-Options`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy-Report-Only`, and (in production) `Strict-Transport-Security`.
- **Accessibility Baseline:** Inertia views aim for semantic headings, accessible form control names, responsive layout across viewports `320px–1536px`, and keyboard search via `CommandPalette`.
