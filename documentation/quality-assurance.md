# MATRAHAK Quality Assurance and Release Gate

## Latest automated verification

The GitHub Actions workflow for commit `7a341c6e55af42dc55356dd45665bbc22bda4ab6` completed successfully:

- Backend PHP syntax checks: passed.
- Laravel feature suite: **71 tests passed, 317 assertions**.
- Frontend TypeScript check and Vite production build: passed.
- CI run: https://github.com/drahmedgabr/matrahak/actions/runs/47308772283

The automated backend suite runs against an in-memory SQLite database. It does not prove behavior under the production MySQL/InnoDB engine or establish that the Namecheap hosting environment is compatible.

## Automated coverage currently present

- Admin authentication, role restrictions, inactive admin rejection, and stock adjustment validation.
- Customer registration, login/logout, password reset policy, customer/admin separation, and customer order ownership.
- Guest checkout validation, server-side product pricing, stock reservation, shipping fees, free-shipping thresholds, coupon calculation/limits, and idempotent retry behavior.
- Order status transition rules, cancellation stock release policy, inventory movement history, and public order tracking privacy.
- Catalog filtering and sorting, wishlist authorization, public/private storefront settings, and endpoint rate limits.
- Private product-image upload lifecycle using Laravel storage fakes, MIME/size validation, failure handling, legacy deletion traversal protection, and temporary URL expiry configuration.
- Baseline HTTP security headers.

## Release blockers / verification still required

- [ ] Complete a browser-based end-to-end customer and admin journey on mobile and desktop. The repository currently has no dedicated frontend browser E2E suite.
- [ ] Run database migrations and checkout/inventory smoke tests against the actual MySQL/InnoDB version used by hosting. Concurrency/overselling behavior must be verified against MySQL, not inferred from SQLite tests.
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
