# Design System Specification — Bookil

**Document Scope:** Tailwind CSS Design Tokens, Typography, Reusable UI Patterns & Accessibility Guidelines  
**Configuration:** [tailwind.config.js](../../tailwind.config.js) · [app.blade.php](../../resources/views/app.blade.php)

---

## 1. Visual Foundations

Bookil's frontend runs on **React 19**, **TypeScript**, **Tailwind CSS 3** (`@tailwindcss/forms`), and **Headless UI** (`@headlessui/react`). All tokens defined below reflect keys declared in `tailwind.config.js`.

---

## 2. Color Tokens (`tailwind.config.js`)

| Tailwind Key | Hex | Usage |
| --- | --- | --- |
| `brand-primary` | `#3525cd` | Primary CTAs, active accents |
| `brand-primary-container` | `#4f46e5` | Highlight containers, primary hover accents |
| `brand-secondary` | `#4648d4` | Secondary accents |
| `brand-tertiary` | `#005338` | Positive status accents |
| `surface` / `surface-bright` | `#faf8ff` | Default page canvas |
| `surface-container-lowest` | `#ffffff` | Card and modal surfaces |
| `surface-container-low` | `#f2f3ff` | Subtle alternating sections |
| `surface-container` | `#eaedff` | Interactive container fills |
| `surface-container-high` | `#e2e7ff` | Active hover fills |
| `surface-container-highest` | `#dae2fd` | Dividers and emphasized panels |
| `surface-dim` | `#d2d9f4` | Muted surfaces |
| `on-surface` | `#131b2e` | Primary dark ink text |
| `on-surface-variant` | `#464555` | Secondary / supporting text |
| `inverse-surface` | `#283044` | Dark surface containers (`BentoHero`, command overlays) |
| `inverse-on-surface` | `#eef0ff` | Text on dark surfaces |
| `outline` | `#777587` | Subtle border outlines |
| `outline-variant` | `#c7c4d8` | Light card and input borders |
| `surface-tint` | `#4d44e3` | Focus rings and subtle tints |

---

## 3. Typography (`app.blade.php` & `tailwind.config.js`)

- **Primary Font Stack (`font-sans`, `font-body`, `font-headline`):** `"Plus Jakarta Sans"`, `Figtree`, system sans fallback.
- **Iconography:** `Material Symbols Outlined` stylesheet loaded in `resources/views/app.blade.php`.
- **Editorial Design Reference:** Color and type tokens align with [Curated Editorial Minimal](../design-prototypes/curated_editorial_minimal/DESIGN.md). Static HTML prototypes sit under `docs/design-prototypes/` and are excluded from release archives via `.gitattributes` `export-ignore`.

---

## 4. Shared UI Component Inventory (`resources/js/Components/`)

| Component | Purpose |
| --- | --- |
| `BentoHero.tsx` | Storefront editorial hero and featured highlights |
| `ProductCard.tsx` | Catalog card linking to `/products/{slug}` with cover, category badge, file format, and formatted IDR price |
| `BookCoverImage.tsx` | Cover renderer with fallback handling when images are absent |
| `Pagination.tsx` | Shared typed pagination component (`store` / `dashboard` / `admin` variants) using safe entity decoding without raw HTML injection |
| `CommandPalette.tsx` | `Ctrl+K` / `Cmd+K` quick navigation dialog built with `@headlessui/react` |
| `SamplePreviewModal.tsx` | Table-of-contents and sample preview modal |
| `InstantCheckoutModal.tsx` | Single-item checkout confirmation modal posting to `/checkout` |
| `StatusBadge.tsx` | Order & payment status pills (`pending`, `paid`, `failed`, `expired`, `refunded`) |
| `QuotaProgressBar.tsx` | Visualizes `download_count` vs `max_downloads` |
| `EntitlementNotice.tsx` | Consistent copy explaining active entitlement window (30 days / max 5 downloads default) |

---

## 5. UI & Accessibility Rules

1. **No Raw HTML Interpolation:** Do not use `dangerouslySetInnerHTML` anywhere in `resources/js/` (enforced by ESLint rule `react/no-danger: error`).
2. **Accessible Controls:** Every form input and interactive button must expose a clear accessible name (explicit `<label>` or `aria-label`).
3. **Viewport Support:** Pages must render without horizontal scroll (`scrollWidth <= innerWidth`) across widths `320px`, `390px`, `768px`, `1024px`, `1280px`, and `1536px`.
4. **Accurate Claims Only:** Do not embed static numeric ratings, speed SLAs, or sales counts not backed by real data (see [CONTENT_TO_CONFIRM.md](../CONTENT_TO_CONFIRM.md)).
