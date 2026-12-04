# MATRAHAK — Architecture & Implementation Plan

**Status:** Phase 7 — Optimization and Deployment (frontend performance optimizations, reproducible dependency lockfiles, admin order date-filter/index optimization, and Wasabi private product-image integration implemented and CI-verified; real Wasabi bucket smoke test and production hosting preflight pending)  
**Target repository:** `drahmedgabr/matrahak`  
**Default branch:** `main`  
**Last updated:** 2026-12-04

## 1. Project goals and constraints

MATRAHAK is an Arabic-first, RTL e-commerce platform for customers in Egypt. The platform will include a customer storefront, a protected administration dashboard, a Laravel REST API, MySQL persistence, inventory and order workflows, and operational documentation.

Non-negotiable constraints:

- Arabic-first customer experience, with natural Egyptian Arabic and correct RTL layout.
- Prices represented in EGP; all monetary calculations performed server-side using integer minor units (piastres) or fixed-precision decimals, never binary floating point.
- Guest checkout remains available; submitting an order creates a **Pending Confirmation** order, not a confirmed sale.
- No online card payment gateway in the initial scope.
- Production deployment must be compatible with Namecheap shared hosting/cPanel without Docker, root access, or a permanently running Node process.
- Application source, Laravel configuration, credentials, and private files stay outside `public_html`. The domain document root points to the intended public deployment directory.
- No newsletter subscription section.
- Do not commit secrets, real customer data, generated dependencies, or production credentials.

## 2. Confirmed runtime and framework baseline

The supplied hosting PHP information reports PHP **8.5.13**. Laravel's official release policy lists Laravel 13 as supporting PHP 8.3–8.5, so the backend baseline is now Laravel **13.x** with PHP **^8.3**. The framework dependency is constrained to `^13.17`; PHPUnit is constrained to `^12.5.12`.

This confirms framework/PHP version compatibility at the published support-policy level. It does **not** prove that Composer is available in the hosting account, that the CLI PHP binary matches the web PHP version, or that dependency installation and runtime tests have succeeded. Those remain deployment checks.

## 3. Repository layout

Use a monorepo with separate deployable applications:

```text
matrahak/
├── frontend/                 # React + Vite + TypeScript storefront/admin UI
│   ├── public/
│   └── src/
│       ├── app/              # Router, providers, app composition
│       ├── components/       # Shared UI primitives
│       ├── features/         # Catalog, cart, checkout, account, admin
│       ├── lib/              # API client, formatting, utilities
│       ├── styles/
│       └── types/
├── backend/                  # Laravel REST API
│   ├── app/
│   ├── bootstrap/
│   ├── config/
│   ├── database/
│   ├── routes/
│   ├── storage/
│   └── tests/
├── documentation/
│   ├── architecture.md
│   ├── api.md
│   └── deployment-cpanel.md
├── .gitignore
└── README.md
```

The tree is a target structure, not a reason to add empty placeholder files everywhere. Add each application and module when its implementation begins. Laravel's `public/` directory is the API web entry point; never expose the Laravel project root.

## 4. Application architecture

### Frontend

- React, Vite, TypeScript, Tailwind CSS, React Router.
- TanStack Query for server state and cache invalidation.
- A schema-based form validation layer shared by form components.
- Shared RTL-aware design tokens and accessible UI primitives.
- Feature-oriented modules; components should not own pricing, stock, shipping, coupon, or order business rules.
- API access centralized behind a typed client. Keep API base URL configurable at build/deployment time and do not embed secrets in frontend assets.
- Build output is static files (for example, `frontend/dist`) and can be served by Apache/cPanel.

Suggested route groups:

| Area | Routes |
|---|---|
| Storefront | `/`, `/categories/:slug`, `/products/:slug`, `/search` |
| Shopping | `/cart`, `/checkout`, `/order/confirmation/:orderNumber` |
| Customer | `/login`, `/register`, `/account`, `/account/orders`, `/wishlist` |
| Public support | `/track-order`, `/pages/:slug`, `/contact` |
| Admin | `/admin/login`, `/admin/*` |

### Backend

Use Laravel 13 as a versioned REST API. Keep responsibilities separated pragmatically:

- Controllers: HTTP concerns, request/response mapping.
- Form Requests: input validation and authorization entry checks.
- Application services/actions: checkout, order status transitions, stock adjustments, coupon application.
- Models and relationships: persistence and basic domain associations.
- Policies/Gates: object-level access and admin permission enforcement.
- API Resources: explicit response serialization; never expose internal model fields by default.
- Events/listeners: only for work that is safe and appropriate for shared hosting; do not require a queue worker for core order correctness.

All money, discount, coupon, shipping, availability, and order total decisions are recalculated by the backend. Client-submitted totals are never trusted.

## 5. Core data model

Initial relational entities (trim or extend only when a real feature requires it):

| Entity | Important fields / relationships |
|---|---|
| users | name, email, password hash, phone, account type |
| roles, permissions, role_user, permission_role | RBAC; server-enforced |
| categories | parent_id, name, slug, image, is_active, sort_order |
| brands | name, slug, is_active |
| products | category_id, brand_id, name, slug, description, status |
| product_images | product_id, path/object key, storage disk, alt_text, sort_order |
| attributes, attribute_values | reusable size/color/material definitions |
| product_variants | product_id, SKU, option combination, price, sale price, stock |
| inventory_movements | variant_id, quantity delta, reason, actor, timestamps |
| carts, cart_items | guest/customer cart and variant quantities |
| wishlists, wishlist_items | customer_id, product_id |
| governorates, shipping_areas | active coverage and server-managed shipping fee |
| coupons, coupon_usages | type, value, validity, minimum, usage limits |
| orders | unique order number, customer/contact/address snapshots, totals, status |
| order_items | product/variant snapshots, quantity, unit price, discount |
| order_status_history | order, old/new status, actor, timestamp, note |
| reviews | product, customer, rating, body, moderation state |
| banners, pages, store_settings | editable storefront content |
| audit_logs | actor, action, target, safe metadata |

Important constraints:

- Unique indexes for product/category slugs, SKU, order number, and coupon code as appropriate.
- Foreign keys and indexes for frequently filtered relations (status/date, phone/order number, product/category, variant/SKU).
- Store order item snapshots so subsequent catalog edits do not alter historical receipts.
- Track stock at variant level. Lock affected inventory rows in a database transaction during order placement/stock reservation to prevent overselling. The agreed policy is to reserve/decrement atomically when the order is submitted, including while it is Pending Confirmation. Do not expire pending orders or release their stock automatically; authorized administration may cancel an order at any stage, including out for delivery or delivered. Cancellation before dispatch (pending, confirmed, preparing) restores reserved stock exactly once. After dispatch/delivery, require an admin note and do not automatically restock; staff must verify the physical return and adjust inventory manually.
- Store monetary values consistently as integer piastres or fixed-precision database decimals and convert only for display.
- Keep customer address/contact snapshots on the order to preserve the placed order details.

## 6. API surface (initial proposal)

Prefix: `/api/v1`. Return consistent JSON errors and validation details. Paginate catalog and admin collections.

| Resource | Endpoints (illustrative) |
|---|---|
| Catalog | `GET /categories`, `GET /products`, `GET /products/{slug}`, `GET /search` |
| Cart | `GET /cart`, `POST /cart/items`, `PATCH /cart/items/{id}`, `DELETE /cart/items/{id}` |
| Wishlist | `GET /wishlist`, `POST /wishlist/items`, `DELETE /wishlist/items/{id}` |
| Checkout | `POST /coupons/validate`, `POST /checkout` |
| Orders | `GET /orders/{orderNumber}` only after secure phone verification; customer history under authenticated account |
| Tracking | `POST /order-tracking/verify` |
| Auth | register, login, logout, password reset using Laravel-supported secure mechanisms |
| Admin catalog | CRUD products, categories, attributes, variants, images |
| Admin operations | orders, customers, shipping, coupons, banners, pages, settings, reports, users/roles |
| Health | `GET /health` with no sensitive configuration details |

Public order tracking must not return personal data until the order number and associated phone have been verified. Avoid enumerable sequential identifiers and apply rate limits to verification endpoints.

## 7. Order lifecycle and inventory rules

Statuses:

1. Pending Confirmation — في انتظار التأكيد
2. Confirmed — تم التأكيد
3. Preparing — جاري التحضير
4. Out for Delivery — جاري التوصيل
5. Delivered — تم التوصيل
6. Cancelled — ملغي

Only authorized staff may perform permitted status transitions. Every transition creates an immutable history row with timestamp and actor. Pending Confirmation orders remain pending and keep their stock reservation until authorized staff manually cancels or advances them; there is no automatic timeout. Administration may cancel at any stage, including after dispatch or delivery. Cancellation before dispatch restores reserved stock exactly once; late cancellation requires an audit note and does not automatically restock until the physical return is verified. Submitted orders are not counted as completed purchases; analytics should distinguish submitted, confirmed, and delivered orders.

Checkout transaction outline:

1. Validate customer contact and address fields.
2. Load variant prices, active coupons, and shipping fee from the database.
3. Lock inventory rows and verify available quantities.
4. Recalculate line discounts, shipping, and final total on the server.
5. Create order and immutable line-item snapshots.
6. Reserve/decrement stock atomically according to the selected policy.
7. Record initial Pending Confirmation status history.
8. Commit, then return order number and safe confirmation details.

Any failure rolls back the entire transaction. Checkout idempotency is enforced with a client UUID key persisted in the same transaction as the order. Retries with the same key and payload replay the original order; a changed payload with the same key is rejected.

## 8. Authentication and authorization

- Customer authentication uses Laravel-supported session/token mechanisms selected according to the final same-domain/subdomain deployment.
- Admin access is separate at the authorization layer, not merely hidden in the frontend.
- Apply policies to every customer-owned resource to prevent IDOR. Customer order detail checks ownership and returns 404 for another customer's order; wishlist queries are scoped to the authenticated user. Public tracking requires order number plus phone and is rate-limited.
- Implement roles suggested by the requirements: Super Admin, Product Manager, Order Manager, Customer Support.
- Enforce permissions on every sensitive backend operation; UI visibility is convenience, not security.
- Rate-limit registration/login, password reset, coupon validation, order creation, and public order tracking. Feature tests verify the configured limits for customer login, password reset, and public order tracking.
- Hash passwords using Laravel's configured secure hasher. Never log passwords, tokens, or full payment/customer secrets.

## 9. cPanel deployment model

Target layout (actual account home path is deployment-specific):

```text
/home/ACCOUNT/projects/matrahak/
├── frontend/                 # source; not web accessible
│   └── dist/                 # built static frontend
├── backend/                  # Laravel source, .env, vendor, storage
│   └── public/               # Laravel public entry point
└── documentation/

/home/ACCOUNT/domains/DOMAIN/public_html/   # only if this is the configured document root
```

Preferred approach: configure the domain's Document Root to the frontend build directory (or a dedicated deployment public directory outside `public_html`, where cPanel permits it), with API requests routed to Laravel's public entry point through a carefully configured same-origin path/subdomain. If the hosting control panel forces the domain root to `public_html`, keep source outside it and place only the minimum public entry point/build artifacts there; symlink/copy deployment must be reviewed for the host's allowed behavior. Never copy Laravel `.env`, source, vendor, or private storage into the web root.

Before deployment, verify from cPanel/SSH availability:

- PHP version satisfies the selected Laravel release.
- Required PHP extensions and MySQL version are available.
- Composer availability (or a safe build process that supplies production dependencies).
- Document-root customization, symlink policy, rewrite support, and upload limits.
- Whether cron is available for Laravel scheduler tasks.
- HTTPS and environment variable handling.

The supplied web PHP information reports PHP 8.5.13 and lists the core extensions expected by Laravel. The PHP information page does not establish Composer availability or CLI PHP parity; verify both from cPanel Terminal before dependency installation. Build the frontend in a Node-capable development/CI environment and upload only static build output. No Node server is needed in production. Configure Laravel production environment, run migrations deliberately with backups, set storage permissions, disable debug, and verify API rewrites.

## 10. Private image storage decision — Wasabi

The implemented product-image storage decision is documented in [Wasabi Private Image Storage](wasabi-private-storage.md). Laravel stores newly uploaded product images in a private Wasabi S3-compatible bucket and remains the only component holding its credentials. The backend returns pre-signed GET URLs with a configurable 240-minute (4-hour) default. The database stores stable object keys and nullable `storage_disk` metadata, never expiring signed URLs. Existing rows with a null disk continue to resolve to their original external/local URL; the legacy local-delete path is retained only for UUID-named files created by the previous uploader. Category image and banner fields remain external URL fields and are not part of this upload flow.

The S3 Flysystem adapter and AWS SDK are present in the Composer manifest and lockfile. Product upload, primary-image replacement, deletion, gallery promotion, API URL serialization, and admin gallery controls are implemented. Feature tests cover successful private upload, URL lifetime, size boundaries, role restrictions, replacement, deletion, failed storage operations, and legacy path traversal. The latest CI run passes 69 backend tests (306 assertions) and the frontend production build. A real Wasabi bucket smoke test is still required. Production must verify bucket privacy, endpoint/region, least-privilege credentials, CORS for browser GET requests, and real signed GET/PUT/DELETE behavior.

## 11. Security, performance, and quality gates

- Validate all data on the backend; use parameterized ORM queries and explicit API resources.
- CSRF/CORS/cookie configuration must match the chosen deployment topology.
- Validate image MIME, extension, and size; generate server-side UUID object keys; store new product images privately in Wasabi and deliver them with expiring signed URLs.
- Existing local product image records remain readable during migration. Their cleanup path accepts only the previous uploader's UUID filename pattern and never treats an arbitrary stored URL as a filesystem path; the path-traversal regression test protects the Laravel public entry point.
- Use HTTPS, secure cookies where applicable, least privilege, sanitized logs, and safe error responses.
- Protect admin actions with authorization and audit important changes.
- Use pagination, eager loading, indexes, image optimization, lazy loading, caching where compatible, and accessible loading/empty/error states. The catalog API eager-loads the product relations used by its response and bounds page size; coupon preview fetches all requested variants in one query with eager-loaded product/category relations (instead of one existence query and one model query per cart item); admin order date filters use half-open timestamp ranges and an index on `orders.created_at`. Leading-wildcard catalog/admin text searches remain unindexed by ordinary B-tree indexes; do not add full-text search until its matching semantics and MySQL execution plans are reviewed.
- Add tests for guest checkout, order ownership, admin RBAC, server-calculated totals, coupons, stock concurrency/cancellation, and order status history.
- Review against OWASP Top 10; do not describe the system as completely secure based only on implementing controls.

## 12. Delivery phases

1. **Analysis & Architecture** — initial architecture and hosting/business-rule decisions.
2. **Foundation** — create Vite/React/TypeScript frontend, Laravel API, environment examples, routing, API client, database connection, and UI foundation.
3. **Storefront** — dynamic homepage, navigation, catalog, categories, search, filters, product details.
4. **Shopping & Checkout** — cart, wishlist, guest checkout, shipping, coupons, order creation and tracking.
5. **Admin Dashboard** — catalog, variants, inventory, orders, customers, shipping, coupons, content, roles/settings.
6. **Security & QA** — authorization, automated tests, edge cases, mobile/desktop end-to-end review.
7. **Optimization & Deployment** — production build, cPanel deployment, backups, operational documentation.

## 13. Decisions to confirm before production implementation

The following are not specified sufficiently to hard-code safely:

- Exact Namecheap plan, PHP version/extensions, MySQL version, and whether the domain document root can be changed.
- Store logo, final brand colors, and the supplied Google Stitch files/assets (not present in this repository at initial inspection).
- Store contact/WhatsApp number and customer support details.
- Governorate/area shipping matrix and shipping fees.
- Pending-order policy: reserve stock at submission with no automatic expiry. Authorized administration may cancel at any order stage; late cancellation (after dispatch/delivery) requires a note and a manual stock decision after physical return verification.
- Return/exchange policy details and customer-facing legal content.
- Admin bootstrap method and initial Super Admin account provisioning.

Until confirmed, use environment/configuration and admin-managed records rather than inventing business values.

## 14. Definition of done

A phase is complete only when its code is committed, documented, and verified with relevant tests or a clearly recorded reason tests could not run. No fake buttons, hardcoded catalog as production data, client-trusted pricing, exposed secrets, or claims of unverified deployment/security.
