# Customer content requiring owner confirmation

This inventory is a release review queue, not legal approval. The owner selected download access for 30 days from payment with at most 5 downloads per purchased item. Unbacked UI ratings, latency claims (`< 2 Detik`), fabricated testimonials, placeholder WhatsApp numbers, TLS version labels, `Enterprise` labels, and tax/fee breakdown rows (`PPN 11%` / `Rp 0`) were removed from customer/admin UI pending owner verification.

Existing legal, privacy, refund, and support wording below remains subject to owner review before publishing to customers. Technical tests do not establish compliance, support capacity, tax treatment, copyright ownership, or provider availability.

Paths below are relative to `resources/js/`. Line numbers reflect the current repository source.

| File:line | Hardcoded claim or business term | Review status |
| --- | --- | --- |
| Pages/Legal/Terms.tsx:20 | Official compliance document | owner must confirm |
| Pages/Legal/Terms.tsx:24 | Bank Indonesia regulatory standard and Midtrans operation | owner must confirm |
| Pages/Legal/Terms.tsx:34 | Official licence, account responsibilities and intellectual property protection | owner must confirm |
| Pages/Legal/Terms.tsx:55 | February 2026 revision date | owner must confirm |
| Pages/Legal/Terms.tsx:133 | Technical books and source-code ZIP contents | owner must confirm |
| Pages/Legal/Terms.tsx:137 | Registration, browsing or purchase constitutes acceptance | owner must confirm |
| Pages/Legal/Terms.tsx:146 | Licensed payment processor and non-storage of card/CVV/bank credentials | owner must confirm; inspect provider payloads and logging on staging |
| Pages/Legal/Terms.tsx:149 | Expiry follows gateway verified status | owner must confirm |
| Pages/Legal/Terms.tsx:158 | 30-day access and 5 downloads | owner must confirm; code-backed listener defaults |
| Pages/Legal/Terms.tsx:161 | Personal device use, Zero-DRM and redistribution prohibitions | owner must confirm; inspect publisher licences and supplied assets |
| Pages/Legal/Terms.tsx:170 | Initial quota 5 and storage URL lifetime 15 minutes | owner must confirm; code-backed limits |
| Pages/Legal/Terms.tsx:173 | Free quota reset following device replacement or file loss | owner must confirm; admin extension requires manual approval |
| Pages/Legal/Terms.tsx:182 | As-is provision and liability disclaimer | owner must confirm |
| Pages/Legal/Terms.tsx:185 | Indonesian governing law and dispute process | owner must confirm |
| Pages/Legal/Privacy.tsx:19 | Compliance with UU PDP No. 27/2022 | owner must confirm with legal review |
| Pages/Legal/Privacy.tsx:23 | Privacy/data protection standard | owner must confirm |
| Pages/Legal/Privacy.tsx:33 | Identity and transaction protection description | owner must confirm |
| Pages/Legal/Privacy.tsx:98 | Identity, orders, payment notifications, IP and download outcomes collected | owner must confirm |
| Pages/Legal/Privacy.tsx:101 | No selling, renting, advertising sharing or tracking | owner must confirm; review Cloudflare, Google Fonts, Bunny Fonts, gateway and mail provider processing |
| Pages/Legal/Privacy.tsx:110 | PCI-DSS Level 1 wording and absence of card/PIN processing or storage | owner must confirm; no certification is inferred from application code |
| Pages/Legal/Privacy.tsx:119 | Essential session cookies and CSRF token only | owner must confirm; inspect actual cookies and third-party requests |
| Pages/Legal/Privacy.tsx:128 | Account update and deletion rights at any time | owner must confirm; financial/audit retention and foreign keys require a defined deletion process |
| Pages/Legal/RefundPolicy.tsx:20 | Digital refund standard | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:24 | Consumer protection and Zero-DRM wording | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:34 | Cancellation, double-billing and digital file guarantee description | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:95 | 30-day/5-download access; refund/chargeback revokes access | owner must confirm; code-backed reversal behavior |
| Pages/Legal/RefundPolicy.tsx:100 | Final sale with no unilateral cancellation | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:109 | Satisfaction guarantee and 100% full refund conditions | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:113 | Double billing qualifies for refund | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:116 | Corrupt file replacement within 2x24 hours | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:119 | Wrong title or substantially different content qualifies | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:129 | `support@bookil.com` and 7-calendar-day claim window | owner must confirm mailbox ownership, monitoring, and claim policy |
| Pages/Legal/RefundPolicy.tsx:132 | Order-number format `BK-[ULID]` | code-backed (`CreateOrderAction`) |
| Pages/Legal/RefundPolicy.tsx:133 | Checkout account email required for claim | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:134 | Screenshots or bank statements required for claim | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:143 | Finance team approves refund claims | owner must confirm |
| Pages/Legal/RefundPolicy.tsx:146 | QRIS/e-wallet refund time 1-3 business days | owner must confirm with provider |
| Pages/Legal/RefundPolicy.tsx:147 | VA/bank refund time 1-2 business days | owner must confirm with provider |
| Pages/Support/Faq.tsx:22 | Midtrans payment methods and deadlines | owner must confirm gateway activation |
| Pages/Support/Faq.tsx:28 | QRIS GoPay/OVO/Dana/BCA QR and bank VA options | owner must confirm available methods |
| Pages/Support/Faq.tsx:33 | QR scan or VA payment instructions | owner must confirm via sandbox purchase |
| Pages/Support/Faq.tsx:38 | Webhook verification and download preparation | code-backed after Task 3.3 wording cleanup; owner confirms gateway latency |
| Pages/Support/Faq.tsx:46 | BCA/Mandiri/BRI/BNI and BI QRIS labels | owner must confirm gateway activation and brand use |
| Pages/Support/Faq.tsx:63 | Payment deadline and expiry follow Midtrans | code-backed (`ProcessPaymentWebhookAction`) |
| Pages/Support/Faq.tsx:79 | No manual receipt upload; gateway notification and status API check | code-backed |
| Pages/Support/Faq.tsx:95 | 30-day / 5-download entitlement | owner must confirm; code-backed listener defaults |
| Pages/Support/Faq.tsx:127 | PDF and EPUB availability & reader compatibility (`Apple Books`, `Send to Kindle`, `ReadEra`) | owner must confirm per uploaded asset |
| Pages/Support/Faq.tsx:141 | Zero-DRM usage rights wording | owner must confirm per publisher agreement |
| Pages/Support/Faq.tsx:367 | `support@bookil.com` help mailbox | owner must confirm mailbox ownership and delivery |
| Layouts/StoreLayout.tsx:303 | Official Midtrans payments label | owner must confirm live merchant activation |
| Layouts/StoreLayout.tsx:385 | Copyright notice | owner must confirm legal entity / publishing rights |
| Layouts/AuthLayout.tsx:72 | Midtrans Snap payment badge | owner must confirm live merchant activation |
| Components/InstantCheckoutModal.tsx & Pages/Orders/Show.tsx | Price totals only (tax/fee rows removed) | owner must supply tax/gateway fee policy if required on checkout/invoices |

The existing legal/refund/privacy wording remains unchanged for owner sign-off; no new refund window, tax treatment, liability policy, or support SLA has been authored.
