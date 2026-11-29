# Technical Architecture Specification — Bookil

**Document Scope:** Application Topology, Data Model, Critical Flows, Concurrency & Error Catalog  

> See [ROUTES_AND_WEBHOOKS.md](ROUTES_AND_WEBHOOKS.md) for route signatures/payloads and [SECURITY_AUDIT.md](SECURITY_AUDIT.md) for control evidence.

---

## 1. Architectural Principles

Bookil uses a monolithic Inertia v2 + Laravel 13 architecture paired with React 19 + TypeScript on the client:

1. **Action-Domain Pattern:** Transactional business rules sit in focused Actions (`CreateOrderAction`, `ProcessPaymentWebhookAction`, `GenerateSecureDownloadAction`, `ExtendEntitlementAction`) rather than fat controllers or models.
2. **Strict Eloquent Mode:** `AppServiceProvider` enables `Model::shouldBeStrict()` across requests and tests to surface lazy-loading bugs, mass-assignment discards, and missing-attribute accesses early.
3. **Fixed-Point Monetary Math:** Order totals and webhook comparisons use PHP `bcadd(..., 2)` and `bccomp(..., 2)` to avoid binary floating-point rounding drift.
4. **Private Asset Isolation:** Uploaded book files reside on `config('bookil.private_disk')`; public covers reside on `public`. Download URLs expire after 15 minutes both at the application signed-route layer and at the storage temporary-URL layer.
5. **No Bearer Tokens in `download_tokens`:** `database/migrations/2026_09_26_000004_drop_bearer_token_from_download_tokens_table.php` removed the earlier `token` column from `download_tokens`. Download authorization uses Laravel `signed` middleware + `OrderItemPolicy::download` + row-locked entitlement quota/expiry state.

---

## 2. System Context

```mermaid
graph TD
    Customer["Customer Browser"]
    Admin["Admin Browser"]
    App["Bookil (Laravel 13 + Inertia v2 + React 19)"]
    PG[("PostgreSQL Database")]
    Redis[("Redis via predis")]
    Midtrans["Midtrans Snap & Status API"]
    PrivateStorage["Private Storage (S3 / R2 / Local)"]
    PublicStorage["Public Storage (Covers)"]
    SMTP["SMTP Relay"]

    Customer <--> App
    Admin <--> App
    App <--> PG
    App <--> Redis
    App <--> Midtrans
    App --> PrivateStorage
    App --> PublicStorage
    App --> SMTP
```

---

## 3. Data Model (ERD)

```mermaid
erDiagram
    users ||--o{ orders : places
    users ||--o{ download_attempts : attempts
    users ||--o{ entitlement_extensions : approves
    categories ||--o{ products : groups
    products ||--o{ order_items : referenced_in
    orders ||--o{ order_items : contains
    orders ||--o{ payments : records
    orders ||--o{ webhook_notifications : logs
    order_items ||--|| download_tokens : grants
    order_items ||--o{ download_attempts : audits
    order_items ||--o{ entitlement_extensions : extends
    download_tokens ||--o{ download_attempts : tracks

    users {
        bigint id PK
        string name
        string email UK
        timestamp email_verified_at
        enum role "customer | admin"
    }

    categories {
        bigint id PK
        string name
        string slug UK
    }

    products {
        bigint id PK
        bigint category_id FK
        string title
        string slug UK
        decimal price "12,2"
        enum file_type "pdf | epub | zip"
        string file_path "hidden"
        string cover_image_path
        boolean is_published
    }

    orders {
        bigint id PK
        string order_number UK "BK-ULID"
        bigint user_id FK
        decimal total_amount "12,2"
        enum status "pending | paid | failed | expired | refunded"
        string payment_method
    }

    order_items {
        bigint id PK
        bigint order_id FK
        bigint product_id FK
        decimal price "12,2"
    }

    payments {
        bigint id PK
        bigint order_id FK
        string external_transaction_id UK
        string payment_type
        decimal gross_amount "12,2"
        enum transaction_status
        json raw_response "hidden"
        timestamp paid_at
    }

    download_tokens {
        bigint id PK
        bigint order_item_id FK,UK
        timestamp expires_at
        int download_count "default 0"
        int max_downloads "default 5"
    }

    download_attempts {
        bigint id PK
        bigint user_id FK
        bigint order_item_id FK
        bigint download_token_id FK
        string access_signature_hash
        string ip_address
        string outcome
        timestamp attempted_at
    }

    webhook_notifications {
        bigint id PK
        bigint order_id FK
        string external_transaction_id
        string event_key UK
        string transaction_status
        json payload
        string result
    }

    entitlement_extensions {
        bigint id PK
        bigint actor_id FK
        bigint order_item_id FK
        int additional_downloads
        int additional_days
        text reason
    }
```

---

## 4. Critical Sequence Flows

### 4.1 Instant Checkout & Snap Creation (`CheckoutController` -> `CreateOrderAction`)

```mermaid
sequenceDiagram
    autonumber
    actor Customer
    participant Ctrl as CheckoutController
    participant Action as CreateOrderAction
    participant DB as PostgreSQL
    participant Snap as MidtransSnapService

    Customer->>Ctrl: POST /checkout {product_id} [auth, verified, throttle:10,1]
    Ctrl->>Action: execute(user, [product_id], notes)
    Action->>DB: BEGIN TRANSACTION (attempts: 3)
    Action->>DB: SELECT products WHERE published ORDER BY id FOR UPDATE
    Action->>Action: Sum product prices via bcadd(..., 2)
    Action->>DB: INSERT orders (pending) + order_items
    Action->>DB: COMMIT
    Ctrl->>Snap: createTransaction(order)
    Snap-->>Ctrl: snap_token + redirect_url
    Ctrl-->>Customer: Redirect /orders/{order_number} (flash snap_token)
```

### 4.2 Webhook Reconciliation & Entitlement Creation

```mermaid
sequenceDiagram
    autonumber
    participant Gateway as Midtrans
    participant Action as ProcessPaymentWebhookAction
    participant DB as PostgreSQL
    participant Events as OrderPaidEvent

    Gateway->>Action: POST /webhooks/midtrans
    Action->>Action: Verify SHA-512 (hash_equals) & check event_key deduplication
    Action->>Gateway: GET /v2/{order_id}/status (authoritative status check)
    Action->>DB: BEGIN TRANSACTION
    Action->>DB: SELECT orders FOR UPDATE & bccomp(gross_amount, total_amount)
    alt Transition to PAID (settlement / capture+accept)
        Action->>DB: Update order status -> paid, upsert payments
        Action->>DB: COMMIT
        Action->>Events: dispatch(OrderPaidEvent)
        Events->>DB: Create download_tokens (max_downloads=5, expires_at=+30d)
        Events->>Events: Queue OrderReceipt after commit
    else Reversal / Refund
        Action->>DB: Update order status & set download_tokens.expires_at = now()
        Action->>DB: COMMIT
    end
```

### 4.3 Signed Download Execution (`DownloadController` -> `GenerateSecureDownloadAction`)

```mermaid
sequenceDiagram
    autonumber
    actor Customer
    participant MW as Middleware (auth, audit, throttle, signed)
    participant Action as GenerateSecureDownloadAction
    participant DB as PostgreSQL
    participant Disk as Private Storage Disk

    Customer->>MW: GET /downloads/{orderItem}?expires=...&signature=...
    MW->>Action: execute(user, orderItem)
    Action->>Action: Authorize OrderItemPolicy::download & verify OrderStatus::PAID
    Action->>DB: BEGIN TRANSACTION -> SELECT download_tokens FOR UPDATE
    Action->>Action: Validate expires_at > now() & download_count < max_downloads
    Action->>Disk: exists(product.file_path)
    Action->>DB: download_tokens.increment('download_count') + INSERT download_attempts ('granted')
    Action->>DB: COMMIT
    Action->>Disk: temporaryUrl(file_path, +15m, ResponseContentDisposition)
    Action-->>Customer: HTTP 302 Location: presigned URL (attachment header served at target URL)
```

---

## 5. Foreign Keys, Concurrency & Domain Exceptions

- **Delete Restrictions:** `orders -> order_items -> download_tokens` cascades on delete. Categories with products, products referenced by `order_items`, users with orders, and orders with payments enforce `restrictOnDelete` (`tests/Feature/BookilConstraintsTest.php`).
- **Exception Catalog (`app/Exceptions/`):** `InvalidWebhookPayloadException`, `InvalidSignatureException`, `ProductUnavailableException`, `PaymentAmountMismatchException`, `UnauthorizedDownloadException`, `OrderNotPaidException`, `InvalidDownloadTokenException`, `DownloadTokenExpiredException`, `DownloadQuotaExceededException`.
- **Verification Scope:** See [READINESS.md](READINESS.md) for current local PostgreSQL test runs, CI checks, and remaining `NOT RUN` Tier 2 staging validations.
