# Bookil evidence status

Branch: `session-1`. Historical Phase E/F implementation checkpoints remain recorded below alongside current post-revival local checks and remaining `NOT RUN` Tier 2 items. This document separates local/CI code evidence from owner-run staging/live verification and does not authorize production deployment.

For the initial local browser QA review (`2026-09-29`), see [Browser QA evidence — 2026-09-29](qa/2026-09-29/REPORT.md).

## Verified locally (current branch maintenance checks)

- Dedicated local PostgreSQL 18.7 test database (`127.0.0.1:5433`, PHP 8.5 with `pdo_pgsql` via `PHP_INI_SCAN_DIR`): `php artisan test --compact --colors=never` passes **217 tests (2008 assertions)** including `tests/Migrations/PostgresRowLockTest.php`, `tests/Migrations/BookilMigrationTest.php`, `tests/Feature/DownloadRouteTest.php`, `tests/Feature/InertiaPropsContractTest.php`, and `tests/Feature/SecurityInvariantsTest.php`.
- Migration reversibility verified against PostgreSQL 18.7: `migrate:fresh`, `migrate:rollback --step=999`, and `migrate` succeeded across all 17 migrations followed by a full green Pest run.
- Playwright Chromium browser E2E (`npx playwright test --reporter=list` seeded with `Database\Seeders\E2ESeeder`): **4 tests passed** (`admin-upload.spec.ts`, `customer-download.spec.ts`, and `responsive-a11y.spec.ts` for public & customer routes across `320`, `390`, `768`, `1024`, `1280`, and `1536` px viewports).
- `php vendor/bin/pint --test` passes (`{"tool":"pint","result":"passed"}`).
- `npm run lint` (ESLint 9 with `noInlineConfig: true`), `npm run typecheck` (`tsc --noEmit`), `npm run build` (`vite build`), `npm audit`, and `composer audit` pass locally with zero vulnerabilities and zero suppression directives.
- Larastan evaluation (Task 4.1): temporary level-5 run on `app/` emitted **47 findings across 13 files** (exceeding the 40-finding cap and implicating locked core money/download files in `app/Actions/` and `app/Services/MidtransSnapService.php`), so `larastan/larastan` and `phpstan.neon` were removed cleanly per task rules.
- Production build verification on an isolated clean clone of `session-1` (`APP_ENV=production`) succeeded for `composer install --no-dev --optimize-autoloader`, `npm ci && npm run build`, `config:cache`, `route:cache`, `view:cache`, `event:cache`, confirmed `/dev/orders/.../simulate-paid` unregistered (`SIMULATE_ROUTE_MATCHES=0`), and verified `php artisan bookil:preflight` exited 1 only on blank placeholder `MIDTRANS_SERVER_KEY` and `TRUSTED_PROXIES`.

## CI evidence (GitHub Actions)

- [Phase E run 36445052868](https://github.com/MasRizqi07/harisenin-bookil-fsd/actions/runs/36445052868) for `83619af800dddee317bb38043f3e93e37a52e2ac`: `status=completed`, `conclusion=success` (197 passed / 1184 assertions on PostgreSQL 16).
- [Phase F run 36445487800](https://github.com/MasRizqi07/harisenin-bookil-fsd/actions/runs/36445487800) for `68fd094fd9d8a6698207737ccc7fdfbd7d214531`: `status=completed`, `conclusion=success`.
- [Session-1 revival run 46253659597](https://github.com/MasRizqi07/harisenin-bookil-fsd/actions/runs/46253659597) for `head_sha=b7c84d162145f76cf3356603dd3b67edb167a145`: `status=completed`, `conclusion=success` (jobs: `production-build`, `test`, and `e2e` all `completed` / `success`). Subsequent local commits on `session-1` after `b7c84d1` await owner push for CI execution.

## Not verified — Tier 2

All entries in [STAGING_VERIFICATION.md](STAGING_VERIFICATION.md) start `NOT RUN`. The owner has not supplied results for:

- Real Midtrans sandbox purchase, actual notifications/replay, provider cancel/expire/refund/chargeback, and event counts.
- Actual private R2/S3 delivery, unsigned object denial, and 15-minute provider URL expiry.
- Cross-customer behavior and signed links through the actual Cloudflare/origin configuration.
- Redis sessions, counters, and workers on the chosen host; shared limits if a second app instance is used.
- Resend SMTP sender verification, paid plan, receipt/reset/verification delivery, and support mailbox ownership.
- CSP Report-Only console review across catalog, payment popup, library, and admin.
- PostgreSQL plus asset backup/restore (`rclone sync --backup-dir` or versioned bucket drill) into a fresh environment, recovery objectives, and deleted/replaced object recovery.
- Catalog/product smoke-load p95/error rate on staging.
- Read-only live-profile preflight using an isolated staging environment.

Fake HTTP/Storage/Mail integrations are test evidence only; they do not substitute for real gateway, storage, or SMTP service runs.

## Owner decisions and reviews still open

- Confirm PostgreSQL host major version matches CI (`postgres:16`) at VPS provisioning time.
- Select private asset backup/versioning strategy (`rclone sync --backup-dir` / versioned S3 backup) since R2 does not expose S3 `GetBucketVersioning` / `PutBucketVersioning`.
- Confirm mailbox/domain ownership, provider plan, legal/tax/support claims, and contact details in [CONTENT_TO_CONFIRM.md](CONTENT_TO_CONFIRM.md).
- Supply Tier 2 staging evidence before live launch. CSP stays `Content-Security-Policy-Report-Only` until owner review.
- Decide whether to purge the historical `taskku` file from public Git history (two exposed password hashes remain in prior commits; rotate affected/reused passwords).

## Tier 3

Live credentials, DNS activation, deployment approval, and real payments remain owner-controlled and NOT verified.
