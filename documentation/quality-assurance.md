# MATRAHAK Quality Assurance and Release Gate

## Latest automated verification

The GitHub Actions workflow for commit `fa7132fe72f1b706a3a93463a84bf790c0173050` completed successfully:

- Backend PHP syntax checks: passed.
- Composer dependency audit: passed.
- npm dependency audit at the high-severity threshold: passed.
- Laravel feature suite on SQLite: **76 tests passed, 1 MySQL-only concurrency test skipped, 339 assertions**.
- Laravel feature suite on **MySQL 8.4 / InnoDB**: **77 tests passed, 344 assertions**, including the simultaneous checkout/overselling test.
- Frontend TypeScript check and Vite production build: passed.
- Playwright browser E2E: **6 tests passed** across desktop Chromium and mobile Chromium (customer registration with validation recovery, wishlist add/remove, guest checkout with coupon validation/order tracking, and admin order confirmation).
- CI run: https://github.com/drahmedgabr/matrahak/actions/runs/47338655394

The backend suite now runs against both in-memory SQLite and MySQL 8.4/InnoDB in CI. The MySQL-only concurrency test starts two independent PHP processes behind a shared barrier and submits separate checkout requests for the same final unit. It verifies exactly one request succeeds, one is rejected, one order is created, and stock ends at zero. This exercises simultaneous requests and InnoDB row locking in CI, but does not establish compatibility with the exact MySQL version and configuration on the Namecheap hosting plan.

## Automated coverage currently present

- Admin authentication, role restrictions, inactive admin rejection, and stock adjustment validation.
- Customer registration, login/logout, password reset policy, customer/admin separation, and customer order ownership.
- Guest checkout validation, server-side product pricing, stock reservation, shipping fees, free-shipping thresholds, coupon calculation/limits, and idempotent retry behavior.
- Order status transition rules, cancellation stock release policy, inventory movement history, and public order tracking privacy.
- Catalog filtering and sorting, wishlist authorization, public/private storefront settings, and endpoint rate limits.
- Private product-image upload lifecycle using Laravel storage fakes, MIME/size validation, failure handling, legacy deletion traversal protection, and temporary URL expiry configuration.
- Baseline HTTP security headers on Laravel responses and the static storefront.
- Static storefront CSP is shipped through `frontend/public/.htaccess`; CI verifies that it is copied into `frontend/dist`. Its effective enforcement still requires `mod_headers` and staging verification on the target host.
- Sensitive account/admin API responses use `Cache-Control: no-store, private` with `Pragma: no-cache` and `Expires: 0`; regression tests ensure public API responses are not forced into that private policy.
- Session cookies default to `Secure` when `APP_ENV=production` (unless explicitly overridden with `SESSION_SECURE_COOKIE`).
- Successful privileged admin mutations are recorded in `admin_audit_logs` with actor, HTTP method, route, target model, response status, IP, and user agent. Request bodies are not stored.
- Simultaneous MySQL/InnoDB checkout race: two independent PHP processes compete for the last unit; exactly one order succeeds and inventory does not become negative.
- Browser-level smoke journeys with mocked API responses; these verify UI flows and request payloads but do not replace live backend integration tests.

## Release blockers / verification still required

- [ ] Extend browser E2E coverage for existing-customer login/password reset, more validation/error paths, and additional admin roles. Current Playwright coverage includes customer registration with password-confirmation failure/recovery, wishlist add/remove, guest checkout with coupon/order tracking, and customer-support order confirmation on desktop and mobile using mocked APIs.
- [ ] Verify the exact MySQL/InnoDB version and configuration used by hosting, then run staging migrations and checkout/inventory smoke tests there. CI now includes a simultaneous MySQL checkout race test, but staging behavior still needs verification.
- [ ] Verify real Wasabi credentials, private bucket access, signed GET URL behavior, upload, replace, delete, failure handling, and expiry/refresh against a non-production bucket.
- [ ] Verify production SMTP delivery for password reset.
- [ ] Verify Namecheap CLI PHP, PHP extensions, Composer, MySQL, writable directories, symlink/rewrite behavior, HTTPS/proxy behavior, and document-root routing.
- [ ] Test backup and recovery, including a database backup before any production migration.
- [ ] Complete the manual OWASP-oriented review. Source review and automated checks now cover authentication/session flows, role middleware, customer order ownership, public tracking data, password-reset enumeration, upload validation, rate limits, dependency advisories, baseline headers, CSP configuration, sensitive-response caching, and successful admin mutation audit logs. Still verify CSRF and CSP behavior on the real staging host, proxy/HTTPS handling, audit-log access/retention, and remaining OWASP categories.
- [ ] Populate and verify the real catalog, approved product photography, shipping areas/fees, customer support details, and store policies. Demo products must not be used for live orders.

## Manual security review notes

The source review found backend role checks on customer/admin routes, customer ownership checks before returning order details, a restricted public tracking response (no address or internal notes), generic password-reset responses that do not reveal account existence, rate limits on login/registration/password reset/order submission/coupon validation/order tracking, and image upload MIME/size checks with private Wasabi storage. The static storefront now ships a CSP policy and successful admin mutations are audited without storing request payloads. These are code-level observations, not proof of security in the deployed environment; real-host header enforcement, CSRF behavior, proxy handling, and audit-log operational controls still need staging verification.


### Source-level review checkpoint — 2026-12-04

The following items were checked directly against the current `main` source. These are code-review observations only; they do not replace staging verification.

**CSRF flow**

- Account and admin endpoints are registered through Laravel's `web:` route group in `backend/bootstrap/app.php`, rather than the stateless API route group. They therefore use Laravel's web middleware stack, including CSRF validation under the normal production middleware configuration.
- Both account and admin frontends first request their respective `/csrf` endpoint, retain the session token, and send it in the `X-CSRF-TOKEN` header on subsequent state-changing requests. Requests include same-origin credentials.
- Current feature tests cover authentication and session flows, but do not explicitly demonstrate rejection of a missing/invalid CSRF token. Confirm this behavior on staging with a real browser/session; do not infer production CSRF enforcement solely from the existing CI suite.

**CSP and transport headers**

- The static storefront policy is in `frontend/public/.htaccess`; the current policy restricts scripts to self, blocks objects and framing, and allows `connect-src 'self'`. It permits HTTPS images and the configured Google Fonts origins.
- CI checks that the CSP text is copied into `frontend/dist/.htaccess`; it does not prove Apache/LiteSpeed has `mod_headers` enabled or that the browser receives/enforces the policy.
- If the deployed API is moved to a separate origin, its exact HTTPS origin must be added to `connect-src` and verified. The current same-origin frontend request paths are consistent with the existing policy.
- HSTS is conditional in the Laravel middleware on a secure request and in the static host file on the HTTPS environment variable. Verify the effective scheme behind the actual hosting proxy and inspect response headers in a browser.

**Administrative audit log access and retention**

- `RecordAdminAuditLog` is attached to authenticated admin route groups. It records successful POST/PUT/PATCH/DELETE operations, actor, route, first route-bound model subject (when present), response status, IP address, and user agent. It intentionally does not store request bodies.
- Current routes expose no audit-log listing or export endpoint; the reviewed code does not provide an in-app audit-log viewer. Access is therefore through the database/hosting operations unless a separately protected viewer is added.
- The migration indexes `created_at` and subject identifiers, but no retention duration, purge command, scheduled cleanup, or archival policy was found in the reviewed source.
- **Release decision required:** choose and document an audit-log retention period and who is authorized to access/export logs. Until that policy is approved and operational controls are verified, mark audit-log access/retention as open. Avoid adding an arbitrary deletion period because it could remove records needed for investigations.

**Review outcome**

No source-level reason was found to bypass the staging checks. The CSRF token flow is wired in the inspected routes and frontend, while the effective CSRF behavior, CSP/header enforcement, proxy HTTPS detection, and audit-log operational policy remain deployment/business decisions requiring evidence from staging.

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
