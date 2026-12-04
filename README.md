# MATRAHAK | مطرحك

Arabic-first e-commerce platform for children's clothing and related products in Egypt.

## Repository structure

- `frontend/` — React, Vite, TypeScript and Tailwind storefront.
- `backend/` — Laravel REST API.
- `documentation/` — architecture, API and cPanel deployment documentation.

## Current status

- [x] Phase 1 — Analysis and Architecture
- [~] Phase 2 — Foundation (Laravel 13 / PHP 8.3–8.5 baseline, catalog and order schema, catalog and guest-order APIs, optional demo catalog committed; runtime verification pending)
- [~] Phase 3 — Storefront (home, searchable shop, product details, persistent cart, and guest checkout and public order tracking UI committed)
- [~] Phase 4 — Cart and Checkout (persistent cart, guest order submission, stock reservation, shipping zone selection, server-side delivery fee calculation, coupon validation and discount application, confirmation state, and public order tracking implemented)
- [~] Phase 5 — Admin Dashboard (session-based admin login, role-guarded order and catalog management, dashboard KPIs, variant stock adjustments, private Wasabi product image uploads with 4-hour signed URLs, primary-image replacement, gallery deletion, and legacy image compatibility implemented; real Wasabi smoke test pending, shipping zone and fee management, server-calculated checkout delivery, coupon administration and redemption, and status history implemented)
- [~] Phase 6 — Security and Testing (71 backend tests / 317 assertions pass on SQLite (the MySQL-only concurrency test is skipped there); 72 backend tests / 320 assertions pass on MySQL 8.4/InnoDB including two simultaneous checkout processes competing for the last unit; 4 Playwright browser E2E tests pass across desktop and mobile; frontend production build passes; customer/admin authorization, private Wasabi image lifecycle, upload size/MIME boundaries, storage failures, product-image path-traversal, public endpoint rate-limit regression, and concurrent overselling are covered; baseline HTTP security headers added; expanded browser E2E coverage, full OWASP, and live-service verification remain pending)
- [~] Phase 7 — Optimization and Deployment (vendor chunking, lazy banner loading, homepage query caching, reproducible dependency lockfiles, indexed sargable admin order date filtering, batched coupon preview variant loading, and private Wasabi product-image storage implemented; real Wasabi bucket preflight, hosting deployment, backup and production smoke tests remain pending)

See [the architecture and implementation plan](documentation/architecture.md), [API documentation](documentation/api.md), [Wasabi private image storage](documentation/wasabi-private-storage.md), and the [QA and production release gates](documentation/quality-assurance.md).

## Local development

### Frontend

```bash
cd frontend
cp .env.example .env
npm ci
npm run dev
```

### Backend

```bash
cd backend
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan matrahak:make-admin admin@example.com --name="Store Admin"
php artisan serve
```

The admin account command prompts for a password and requires at least 12 characters. Do not commit admin credentials. The admin panel is available at `/admin` after the frontend and Laravel web routes are deployed.

The frontend expects the API at `/api/v1` by default. Set `VITE_API_BASE_URL` in the frontend environment when using a separate API host.

## Deployment

The production frontend is a static build (`frontend/dist`). Laravel runs through the hosting account's supported PHP web handler; no persistent Node process or Docker container is required. Keep application source and secrets outside the public web root. Follow [the cPanel deployment guide](documentation/deployment-cpanel.md) and verify its instructions against the actual hosting plan.
