# Bookil Security Architecture & Controls Reference

This document maps Bookil's implemented security controls directly to application source files and automated tests. All verification referenced here reflects local and CI test doubles/PostgreSQL runs; live production/staging checks remain `NOT RUN` until owner execution (see [READINESS.md](READINESS.md) and [STAGING_VERIFICATION.md](STAGING_VERIFICATION.md)).

---

## 1. Threat Model & Control Matrix

| Control Area | Threat Addressed | Implementation in Code | Automated Tests |
| --- | --- | --- | --- |
| Access Control & IDOR | Reading another customer's orders or downloading purchased items | `OrderPolicy::view`, `OrderItemPolicy::download`, `EnsureUserIsAdmin` (`admin` alias) | `tests/Feature/RoutingGuardsTest.php`, `tests/Feature/DownloadRouteTest.php`, `tests/Feature/Admin/AdminOrderTest.php` |
| Role Mass Assignment | Escalating privileges during registration/profile updates | `User::$fillable` excludes `role` (`app/Models/User.php`) | `tests/Feature/BookilModelsTest.php` |
| Checkout Price Tampering & Races | Modifying price in request body or racing product updates | `CreateOrderAction` locks rows (`lockForUpdate()`) and sums DB `price` with `bcadd(..., 2)` | `tests/Feature/Actions/CreateOrderActionTest.php`, `tests/Migrations/PostgresRowLockTest.php` |
| Webhook Forgery & Replay | Fabricated settlement webhooks or replay double-granting | `ProcessPaymentWebhookAction` validates SHA-512 with `hash_equals()`, verifies Midtrans status API, checks `bccomp`, deduplicates via `webhook_notifications.event_key` | `tests/Feature/Actions/ProcessPaymentWebhookActionTest.php`, `tests/Feature/PaymentWebhookRouteTest.php` |
| Email Verification Gate | Unverified users purchasing before confirming inbox ownership | Checkout route requires `['auth', 'verified', 'throttle:10,1']` (`routes/web.php`) | `tests/Feature/CustomerIntegrityTest.php` |
| Response & Transport Headers | MIME sniffing, clickjacking, missing HSTS in production, CSP baseline | `SecurityHeaders` sets `X-Content-Type-Options: nosniff`, `X-Frame-Options: DENY`, `Referrer-Policy`, `Permissions-Policy`, `Content-Security-Policy-Report-Only`, and `Strict-Transport-Security` when `app()->isProduction()` | `tests/Feature/DeploymentWiringTest.php` |

---

## 2. Private File Storage Isolation

E-book files uploaded by administrators (`AdminProductController::store` / `update`, validated by `StoreProductRequest` / `UpdateProductRequest`) are stored on `config('filesystems.private_disk')` (`local` in dev/test; `s3` for R2/S3 in production), while cover images are written separately to the `public` disk.

- Private disk files (`storage/app/private` in local driver, private S3/R2 bucket in remote environments) are never linked under `public/storage`.
- `GenerateSecureDownloadAction` confirms file presence on the private disk before incrementing quota or returning a temporary URL.
- `storage:link` only exposes `storage/app/public` for cover thumbnails.

Evidence: `app/Http/Controllers/Admin/AdminProductController.php`, `tests/Feature/Admin/AdminProductTest.php`, `tests/Feature/Actions/GenerateSecureDownloadActionTest.php`.

---

## 3. Signed Downloads, Entitlement Quota & Audit (No Database Bearer Tokens)

Early schema planning (`docs/bookil-foundation.md`) included a SHA-256 `token` digest column on `download_tokens`. That design was **replaced** before implementation completion: migration `database/migrations/2026_09_26_000004_drop_bearer_token_from_download_tokens_table.php` dropped `download_tokens.token` and its unique index.

Current download authorization combines four independent checks:

1. **HMAC SHA-256 Temporary Signed Route (`signed` middleware):**
   `CustomerDashboardController` and `CustomerOrderController` generate short-lived links via `URL::temporarySignedRoute('downloads.process', now()->addMinutes(15), ['orderItem' => $item->id])`. Laravel's `signed` middleware (`routes/web.php`) validates `?expires=...&signature=...` before controller execution. Invalid or tampered signatures trigger a `403` response; `AuditRejectedDownload` middleware hashes only the incoming `signature` query value (`hash('sha256', $signature)`) into `download_attempts` with 60-second cache deduplication per identity/item/outcome.
2. **Authenticated Ownership Policy (`OrderItemPolicy::download`):**
   Requires the authenticated `User` to match `$orderItem->order->user_id`. Admins do not bypass customer download ownership (`OrderItemPolicy::download`).
3. **Paid Order + Row-Locked Entitlement Check (`GenerateSecureDownloadAction`):**
   Verifies `order.status === OrderStatus::PAID`, then inside `DB::transaction()` locks the `download_tokens` row using `lockForUpdate()`, asserting `expires_at > now()` (30-day default set by `GenerateDownloadTokensForPaidOrder`) and `download_count < max_downloads` (5-download default). Reversals/refunds in `ProcessPaymentWebhookAction` set `expires_at = now()`, locking out further requests (existing issued 15-minute storage presigned URLs remain valid until their 15-minute storage expiry, documented in `docs/RUNBOOK.md`).
4. **Atomic Quota Increment & 15-Minute Storage URL:**
   Only after all checks and `$disk->exists($filePath)` pass does `GenerateSecureDownloadAction` call `Storage::disk($diskName)->temporaryUrl($filePath, now()->addMinutes(15))`, increment `download_count` (+1), write `'granted'` to `download_attempts`, and return `302` redirect to that expiring storage URL (for the `local` disk, `AppServiceProvider` configures `serveUsing(...)` to serve `download($path, headers: $headers)`).

Evidence: `database/migrations/2026_09_26_000004_drop_bearer_token_from_download_tokens_table.php`, `app/Policies/OrderItemPolicy.php`, `app/Actions/Downloads/GenerateSecureDownloadAction.php`, `app/Listeners/GenerateDownloadTokensForPaidOrder.php`, `app/Http/Middleware/AuditRejectedDownload.php`, `tests/Feature/DownloadRouteTest.php`, `tests/Feature/Actions/GenerateSecureDownloadActionTest.php`.

---

## 4. Financial Integrity & Concurrency Locking

- **Fixed-Point Totals:** `CreateOrderAction` sums product prices with `bcadd(..., 2)` (`app/Actions/Orders/CreateOrderAction.php`). `ProcessPaymentWebhookAction` checks `bccomp($grossAmount, $order->total_amount, 2) === 0` (`app/Actions/Payments/ProcessPaymentWebhookAction.php`).
- **Row Locking:** `CreateOrderAction`, `ProcessPaymentWebhookAction`, `GenerateSecureDownloadAction`, and `ExtendEntitlementAction` use `lockForUpdate()` inside `DB::transaction()`. `tests/Migrations/PostgresRowLockTest.php` opens two distinct PostgreSQL connections and verifies `SQLSTATE 55P03` lock rejection under a `500 ms` `lock_timeout`.
- **Constant-Time Signature Check:** Midtrans SHA-512 signatures are verified via `hash_equals()` in `ProcessPaymentWebhookAction`.
- **Commit-Safe Receipts:** `SendOrderReceipt` implements `ShouldQueue` + `ShouldQueueAfterCommit` (`tests/Migrations/ReceiptCommitBoundaryTest.php` proves rolled-back transactions dispatch zero queued receipts). Order confirmation emails link to `orders.show`, never signed download URLs (`tests/Feature/OrderReceiptTest.php`).

---

## 5. Rate Limiting, Retention & Security Headers

| Control | Behavior | Evidence |
| --- | --- | --- |
| Checkout throttle | `throttle:10,1` per authenticated user (`routes/web.php`) | `tests/Feature/CheckoutRateLimitTest.php` |
| Download throttle | `RateLimiter::for('downloads')`: 30/min per user ID or IP (`AppServiceProvider`) + deduplicated `denied_throttled` logging | `tests/Feature/DownloadRouteTest.php` |
| Auth & verification throttles | `6/min` on email verification resend (`routes/auth.php`) | `tests/Feature/CustomerIntegrityTest.php` |
| Audit log pruning | `model:prune` scheduled daily (`routes/console.php`): `DownloadAttempt` (90 days), `WebhookNotification` (180 days). Orders, items, payments, and `entitlement_extensions` are never pruned. | `tests/Feature/DownloadAuditRetentionTest.php` |
| CSP mode | `SecurityHeaders` emits `Content-Security-Policy-Report-Only` (report-only; owner reviews staging logs before enforcement) | `app/Http/Middleware/SecurityHeaders.php`, `tests/Feature/DeploymentWiringTest.php` |
| Trusted proxies & scheme | `TRUSTED_PROXIES` configured explicitly in production (`bootstrap/app.php`); HTTPS forced in production (`AppServiceProvider`); `bookil:preflight` enforces explicit proxies and non-sandbox production flags | `tests/Feature/BookilPreflightTest.php`, `tests/Feature/DeploymentWiringTest.php` |
