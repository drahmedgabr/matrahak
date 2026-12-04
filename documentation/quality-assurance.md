# MATRAHAK Quality Assurance and Release Gate

## Latest automated verification

The GitHub Actions workflow for commit `ade803ce430349ac2060951cd5216d421ef27e08` completed successfully:

- Backend PHP syntax checks: passed.
- Laravel feature suite on SQLite: **71 tests passed, 1 MySQL-only concurrency test skipped, 317 assertions**.
- Laravel feature suite on **MySQL 8.4 / InnoDB**: **72 tests passed, 320 assertions**, including the simultaneous checkout/overselling test.
- Frontend TypeScript check and Vite production build: passed.
- Playwright browser E2E: **4 tests passed** across desktop Chromium and mobile Chromium (customer checkout with coupon validation/order tracking and admin order confirmation).
- CI run: https://github.com/drahmedgabr/matrahak/actions/runs/47335851973

The backend suite now runs against both in-memory SQLite and MySQL 8.4/InnoDB in CI. The MySQL-only concurrency test starts two independent PHP processes behind a shared barrier and submits separate checkout requests for the same final unit. It verifies exactly one request succeeds, one is rejected, one order is created, and stock ends at zero. This exercises simultaneous requests and InnoDB row locking in CI, but does not establish compatibility with the exact MySQL version and configuration on the Namecheap hosting plan.

## Automated coverage currently present

- Admin authentication, role restrictions, inactive admin rejection, and stock adjustment validation.
- Customer registration, login/logout, password reset policy, customer/admin separation, and customer order ownership.
- Guest checkout validation, server-side product pricing, stock reservation, shipping fees, free-shipping thresholds, coupon calculation/limits, and idempotent retry behavior.
- Order status transition rules, cancellation stock release policy, inventory movement history, and public order tracking privacy.
- Catalog filtering and sorting, wishlist authorization, public/private storefront settings, and endpoint rate limits.
- Private product-image upload lifecycle using Laravel storage fakes, MIME/size validation, failure handling, legacy deletion traversal protection, and temporary URL expiry configuration.
- Baseline HTTP security headers.
- Simultaneous MySQL/InnoDB checkout race: two independent PHP processes compete for the last unit; exactly one order succeeds and inventory does not become negative.
- Browser-level smoke journeys with mocked API responses; these verify UI flows and request payloads but do not replace live backend integration tests.

## Release blockers / verification still required

- [ ] Extend browser E2E coverage for customer registration/login, wishlist, coupon application, validation/error paths, and additional admin roles. Current Playwright coverage exercises guest checkout/order tracking and customer-support order confirmation on desktop and mobile using mocked APIs.
- [ ] Verify the exact MySQL/InnoDB version and configuration used by hosting, then run staging migrations and checkout/inventory smoke tests there. CI now includes a simultaneous MySQL checkout race test, but staging behavior still needs verification.
- [ ] Verify real Wasabi credentials, private bucket access, signed GET URL behavior, upload, replace, delete, failure handling, and expiry/refresh against a non-production bucket.
- [ ] Verify production SMTP delivery for password reset.
- [ ] Verify Namecheap CLI PHP, PHP extensions, Composer, MySQL, writable directories, symlink/rewrite behavior, HTTPS/proxy behavior, and document-root routing.
- [ ] Test backup and recovery, including a database backup before any production migration.
- [ ] Complete a manual OWASP-oriented review of authentication/session handling, authorization, input validation, file handling, API exposure, dependency risk, and deployment configuration.
- [ ] Populate and verify the real catalog, approved product photography, shipping areas/fees, customer support details, and store policies. Demo products must not be used for live orders.

## Manual staging smoke test

1. Deploy the exact tested commit to a staging environment, not production.
2. Confirm the application health endpoint, frontend deep links, API routes, and admin routes.
3. Register/login a customer, request a password reset email, and verify order history ownership.
4. Browse/filter products, add/remove wishlist items, and adjust cart quantities.
5. Submit a guest order with a valid shipping area and coupon; verify server-calculated totals and stock reservation.
6. Retry the same checkout request with the same idempotency key; verify only one order and one stock reservation exist.
7. Verify order tracking with the correct phone and denial with an incorrect phone.
8. Log in with each admin role and verify permitted and forbidden actions.
9. Upload, replace, and delete product images through the real private Wasabi bucket.
10. Verify backups and document rollback steps before any production migration.

## Deployment policy

A successful CI run is necessary but not sufficient for production readiness. Do not deploy to production or accept live orders until every applicable release blocker above has been checked and the hosting-specific deployment procedure has been verified.
