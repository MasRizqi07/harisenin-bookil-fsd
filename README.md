# Bookil Digital Bookstore Platform

Full-stack digital e-book storefront built with Laravel 13, Inertia.js v2, React 19, TypeScript, and Tailwind CSS 3. Includes server-calculated pricing (`bcadd`), Midtrans Snap checkout & webhook reconciliation, authenticated email-verified purchasing, and time-limited signed digital delivery from private storage.

> **Verification status:** Core application workflows, schema constraints, and PostgreSQL row-locking behavior are tested locally (see [READINESS.md](docs/READINESS.md)). Live external integrations (Midtrans gateway/webhooks, private R2/S3 delivery, SMTP relay, Cloudflare proxy, Redis workers, and backup/restore drills) are **not verified** in this repository (`NOT RUN` in [STAGING_VERIFICATION.md](docs/STAGING_VERIFICATION.md)).

---

## Architecture Overview

```mermaid
graph TB
    subgraph Client ["Client (React 19 + TypeScript + Tailwind CSS 3)"]
        Browser["Browser / Mobile"]
        SPA["Inertia v2 Pages + Command Palette"]
    end

    subgraph App ["Application (Laravel 13 - PHP 8.5)"]
        Routes["routes/web.php + auth.php"]
        Middleware["Middleware (auth, verified, admin, signed, download.audit, throttle)"]
        Actions["Domain Actions (CreateOrder, ProcessPaymentWebhook, GenerateSecureDownload, ExtendEntitlement)"]
        Events["OrderPaidEvent -> GenerateDownloadTokensForPaidOrder & SendOrderReceipt"]
    end

    subgraph StorageGateway ["External Services & Storage"]
        Midtrans["Midtrans Snap & Status API (SHA-512)"]
        PrivateDisk["Private Disk (S3 / R2 / Local)"]
        PublicDisk["Public Disk (Book Covers)"]
        SMTP["SMTP Relay (Order Receipts & Auth)"]
    end

    subgraph Data ["Database & Cache"]
        PG[("PostgreSQL (ACID + Row Locking)")]
        Redis[("Redis via predis")]
    end

    Browser <--> SPA
    SPA <--> Routes
    Routes --> Middleware
    Middleware --> Actions
    Actions --> PG
    Actions --> Redis
    Actions --> Events
    Actions <--> Midtrans
    Actions --> PrivateDisk
    Events --> SMTP
    SPA --> PublicDisk
```

---

## Implemented Capabilities

- **Public Storefront & Catalog (`/` / `/products/{slug}`):** Published product catalog (`is_published = true`), category filters, price sorting, case-insensitive search, table-of-contents preview modal, and quick navigation via `CommandPalette`.
- **Checkout & Midtrans Snap (`POST /checkout`, `GET /orders/{order_number}`):** Authenticated + email-verified checkout with `lockForUpdate()` product price locking, fixed-point decimal recalculation (`bcadd`), rate limit (`throttle:10,1`), and Snap token creation.
- **Webhook & CLI Reconciliation (`POST /webhooks/midtrans`, `bookil:reconcile`):** Constant-time (`hash_equals`) HMAC SHA-512 signature validation, gateway status cross-check, exact `bccomp` amount matching, event deduplication in `webhook_notifications`, idempotent settlement handling, and reversal/refund entitlement expiration.
- **Signed Digital Delivery (`GET /downloads/{orderItem}`):** Enforced by `auth`, `download.audit`, `throttle:downloads` (30 requests/minute), `signed` middleware, `OrderItemPolicy::download`, and row-locked quota/expiry enforcement (`GenerateSecureDownloadAction`: default 5 downloads / 30 days via `GenerateDownloadTokensForPaidOrder`). Redirects to a 15-minute storage `temporaryUrl` (S3/R2 or `local` signed stream).
- **Admin Portal (`/admin/*`):** Executive summary metrics (`AdminDashboardController`), streaming UTF-8 BOM sales CSV export, product CRUD with separate public cover & private e-book disks, category CRUD protected by foreign-key restrictions, and audited entitlement extension (`ExtendEntitlementAction`).

---

## Tech Stack

| Layer | Technology |
| --- | --- |
| Backend | Laravel 13 (`^13.0`), PHP `^8.5`, `Model::shouldBeStrict()` |
| Frontend | Inertia.js v2 (`@inertiajs/react`), React 19, TypeScript 5, Tailwind CSS 3, Headless UI |
| Database | PostgreSQL (tested against PostgreSQL 16 in CI and PostgreSQL 18 locally) |
| Cache / Queue | Redis via `predis/predis` |
| Storage | Private disk (`local` locally; S3/Cloudflare R2 via `league/flysystem-aws-s3-v3` in staging/production) |
| Payments | Midtrans Snap & Status HTTP API |
| Tooling | Pest PHP 4, Laravel Pint, ESLint 9 (`noInlineConfig`), TypeScript `tsc`, Vite 6 |

---

## Local Setup

1. Install backend and frontend dependencies:
   ```bash
   composer install
   npm install
   ```
2. Configure environment and encryption key:
   ```bash
   cp .env.example .env
   php artisan key:generate
   ```
   Set PostgreSQL connection variables (`DB_CONNECTION=pgsql`, `DB_HOST`, `DB_PORT`, `DB_DATABASE`, `DB_USERNAME`, `DB_PASSWORD`) in `.env`.
3. Run migrations, seed categories, link public storage, and build assets:
   ```bash
   php artisan migrate --seed
   php artisan storage:link
   npm run build
   ```
4. Start the local development stack (`artisan serve`, `queue:listen`, `pail`, Vite):
   ```bash
   composer dev
   ```

---

### Running Tests with PostgreSQL Parity

`phpunit.xml` defaults to `DB_CONNECTION=sqlite` (`:memory:`) and array cache/session/mail drivers for offline convenience. Plain `php artisan test` or `./vendor/bin/pest` therefore executes on SQLite and explicitly skips `tests/Migrations/PostgresRowLockTest.php` with:

> `PostgreSQL is required to verify real row locking.`

To verify real PostgreSQL behavior (including `SQLSTATE 55P03` row-lock contention within a 500 ms timeout and case-insensitive search queries), override the database environment variables against a dedicated empty PostgreSQL database matching CI (PostgreSQL 16):

```bash
# Bash / Linux / macOS
DB_CONNECTION=pgsql \
DB_HOST=127.0.0.1 \
DB_PORT=5432 \
DB_DATABASE=bookil_test \
DB_USERNAME=bookil \
DB_PASSWORD=secret \
php artisan test --compact --colors=never
```

```powershell
# PowerShell (Windows) — adjust host/port/password for your local PostgreSQL instance
$env:DB_CONNECTION = 'pgsql'
$env:DB_HOST = '127.0.0.1'
$env:DB_PORT = '5432'
$env:DB_DATABASE = 'bookil_test'
$env:DB_USERNAME = 'postgres'
$env:DB_PASSWORD = ''
php artisan test --compact --colors=never
```

If `pdo_pgsql` is enabled in a separate INI snippet during local checks without editing global `php.ini`, set `PHP_INI_SCAN_DIR` before invoking PHP. Local Laravel Sail (`compose.yaml`) installation was skipped because the local Docker daemon (`docker info`) is not running; CI provides the `postgres:16` service container in `.github/workflows/tests.yml`.

```bash
# PHP formatting, JS lint, typecheck, and production asset build
php vendor/bin/pint --test
npm run lint
npm run typecheck
npm run build
```

---

## Repository Layout

- `app/` — Actions, Commands, Enums, Events, Exceptions, Controllers, Middleware, Form Requests, Listeners, Mail, Models, Policies, Providers, Services
- `resources/js/` — `Components/`, `Layouts/`, `Pages/`, `types/`
- `routes/` — `web.php`, `auth.php`, `console.php`
- `database/` — Migrations, factories, seeders
- `tests/` — Feature tests, migration & PostgreSQL row-lock tests, Unit tests
- `docs/` — Architecture, requirements, UI specs, routes/webhooks, security, deployment, operations, verification runbooks, and browser QA capture logs

---

## Documentation Index

| Document | Topic |
| --- | --- |
| [docs/PRD.md](docs/PRD.md) | Product scope, personas, functional/non-functional requirements, business rules |
| [docs/Architecture.md](docs/Architecture.md) | System boundaries, ERD, sequence flows, concurrency, exceptions |
| [docs/design/Design_system.md](docs/design/Design_system.md) | Visual tokens, typography, component patterns, accessibility rules |
| [docs/design/Design.md](docs/design/Design.md) | Sitemap, page states, Inertia patterns, responsive layout notes |
| [docs/ROUTES_AND_WEBHOOKS.md](docs/ROUTES_AND_WEBHOOKS.md) | HTTP routes, Inertia contracts, signed downloads, Midtrans webhook & CLI reconcile |
| [docs/SECURITY_AUDIT.md](docs/SECURITY_AUDIT.md) | Security controls, storage isolation, signed downloads, rate limits, retention |
| [docs/DEPLOYMENT.md](docs/DEPLOYMENT.md) | Single-VPS topology, env matrix, Nginx/Cloudflare, Supervisor/cron, backup limitations |
| [docs/RUNBOOK.md](docs/RUNBOOK.md) | Incident triage, manual reconcile, entitlement extension, backup/restore drill |
| [docs/STAGING_VERIFICATION.md](docs/STAGING_VERIFICATION.md) | Tier 2 staging verification checklist and run log template |
| [docs/READINESS.md](docs/READINESS.md) | Local vs CI vs Tier 2/3 evidence summary |
| [docs/CONTENT_TO_CONFIRM.md](docs/CONTENT_TO_CONFIRM.md) | Owner-pending copy, contact, legal/tax, and mailbox items |
| [docs/qa/2026-09-29/REPORT.md](docs/qa/2026-09-29/REPORT.md) | Browser QA artifact log (`2026-09-29`) |
| [docs/bookil-foundation.md](docs/bookil-foundation.md) | Historical Phase 0 data-foundation checkpoint note |

---

## License

Open-source software licensed under the MIT license (as declared in [composer.json](composer.json)).
