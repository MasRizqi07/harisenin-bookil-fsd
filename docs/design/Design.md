# Information Architecture & Page UX Specification — Bookil

**Document Scope:** Sitemap, Page States, Layouts & Frontend Data Flow  
**Related:** [Design_system.md](Design_system.md) · [ROUTES_AND_WEBHOOKS.md](../ROUTES_AND_WEBHOOKS.md) · [Browser QA Report](../qa/2026-09-29/REPORT.md)

---

## 1. Sitemap & Layout Shells

Bookil groups pages under three shared layouts (`resources/js/Layouts/`):
- **`StoreLayout.tsx`:** Storefront header (navigation links, `CommandPalette` trigger, auth/admin links), footer links (`/faq`, `/terms`, `/privacy`, `/refund-policy`). Used across public catalog, product detail, customer dashboard/orders, support, and legal pages.
- **`AuthLayout.tsx`:** Split/focused shell for `/login`, `/register`, `/forgot-password`, `/reset-password`, and `/verify-email`.
- **`AdminLayout.tsx`:** Persistent admin sidebar/mobile drawer navigation for `/admin/dashboard`, `/admin/products`, `/admin/categories`, and `/admin/orders`.

```mermaid
graph TD
    Root["Bookil"]
    subgraph Public ["Public Routes"]
        Home["Catalog /"]
        Detail["Product Detail /products/{slug}"]
        Support["/faq, /terms, /privacy, /refund-policy"]
        Auth["/login, /register, /forgot-password"]
    end
    subgraph Customer ["Customer Portal (auth)"]
        Verify["/verify-email (required before /checkout)"]
        Library["Digital Library /dashboard & /library"]
        Invoice["Order Invoice /orders/{order_number}"]
        Profile["Profile Settings /profile"]
    end
    subgraph Admin ["Admin Portal (auth + admin)"]
        AdminDash["Analytics Dashboard /admin/dashboard"]
        AdminProd["Products CRUD /admin/products"]
        AdminCat["Categories CRUD /admin/categories"]
        AdminOrd["Orders & Entitlements /admin/orders"]
    end
    Root --> Public
    Root --> Customer
    Root --> Admin
```

---

## 2. Page Specifications

### 2.1 Public Catalog (`resources/js/Pages/Products/Index.tsx`)
- Renders `BentoHero` on initial unfiltered view plus category filter pills, price/recency sort controls, debounced search input (`router.get`), responsive product grid (`ProductCard`), and shared `Pagination` (`variant="store"`).
- **Empty State:** Displays clear reset action when search/filter criteria return zero published items.

### 2.2 Product Detail (`resources/js/Pages/Products/Show.tsx`)
- Displays cover art, category badge, title, author, description, file format, IDR price, related products, `SamplePreviewModal`, and purchase CTA.
- **Unauthenticated / Unverified Handling:** Guests are directed to login; unverified authenticated users are informed email verification is required before checkout; verified users open `InstantCheckoutModal`.

### 2.3 Order Invoice & Snap Modal (`resources/js/Pages/Orders/Show.tsx`)
- Renders order status badge (`StatusBadge`), line items, transaction records, and payment/download actions.
- When `status === 'pending'` and flash `snap_token` is present (or Snap script is configured), triggers `window.snap.pay(...)` callbacks using typed `SnapResult` handlers (`resources/js/types/index.d.ts`).
- When `status === 'paid'`, lists temporary signed download links generated server-side with current quota (`QuotaProgressBar`) and expiry timestamp.

### 2.4 Customer Digital Library (`resources/js/Pages/Dashboard.tsx`)
- Lists past orders and purchased e-books with entitlement state (`active`, `expired`, `exhausted`), remaining download counts, 15-minute signed download buttons when active, and `Pagination` (`variant="dashboard"`).

### 2.5 Admin Portal (`resources/js/Pages/Admin/*`)
- **`Admin/Dashboard.tsx`:** Displays gross revenue, order counts, conversion/product metrics, top products, revenue breakdowns, recent transactions table, and CSV export link.
- **`Admin/Products/Index.tsx` & `Form.tsx`:** Searchable table with publish toggle (`PATCH toggle-publish`), edit/delete actions, and multipart upload form (`file` to private disk, `cover_image` to public disk).
- **`Admin/Categories/Index.tsx`:** Category list and inline create/edit/delete forms with server-enforced constraint errors if categories still contain products.
- **`Admin/Orders/Index.tsx` & `Show.tsx`:** Case-insensitive order search (`order_number`, customer name/email), order detail view, safely formatted gateway payload inspector (`formatGatewayPayload`), and `ExtendEntitlement` form (`additional_downloads`, `additional_days`, `reason`).

---

## 3. State Handling & Prototypes

- **Flash & Errors:** Validation and server messages pass via Inertia shared props (`auth`, `flash`) in `HandleInertiaRequests`.
- **Prototypes:** Reference HTML/CSS mockups used during UI construction are archived under [docs/design-prototypes/](../design-prototypes/) and excluded from release archives (`.gitattributes`).
