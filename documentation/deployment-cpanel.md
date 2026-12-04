# cPanel Deployment Notes

## Target layout

Keep the repository checkout and application source outside `public_html`. A typical account layout is:

```text
/home/ACCOUNT/projects/matrahak/
  frontend/       # source and build workspace
  backend/        # Laravel source, .env, vendor, storage
/home/ACCOUNT/domains/DOMAIN/public_html/  # only the configured public entry point/build if required
```

Prefer configuring the domain document root to a dedicated public deployment directory outside `public_html`, if the hosting plan allows it. If the account requires `public_html`, deploy only public build artifacts and the minimum reviewed entry point there. Never expose Laravel source, `.env`, `vendor`, logs, or private storage.


## Verified and pending preflight

The supplied cPanel web PHP information previously showed PHP 8.5.13 and the required PHP extensions, including PDO MySQL, GD, intl, mbstring, fileinfo, ZIP, cURL, and OpenSSL. This is a **web-handler** check only; it does not verify the CLI PHP binary, Composer, MySQL server version, or writable paths.

Before the first production release, complete and record each item below:

- [ ] Verify Terminal/SSH uses PHP 8.3–8.5 and that `php -v` and `php -m` show the expected runtime and extensions.
- [ ] Verify Composer 2 is available to that same CLI PHP runtime.
- [ ] Verify MySQL/InnoDB version and create a dedicated database and least-privilege database user in cPanel.
- [ ] Confirm the domain document root can point to the frontend static build, or agree on a reviewed public-only deployment layout.
- [ ] Confirm same-origin routing sends `/api/v1/*` and `/admin-api/*` to Laravel's `backend/public/index.php`, while all other storefront paths fall back to the frontend `index.html`. Do not deploy until route precedence and rewrites have been tested.
- [ ] Confirm HTTPS, secure session cookies, upload limits, writable Laravel runtime directories, and the uploads protection rules under the actual LiteSpeed/Apache configuration. Confirm `mod_headers` is enabled so the static storefront `.htaccess` applies CSP and browser security headers; verify the effective headers in a real browser on staging.
- [ ] Configure `WASABI_ACCESS_KEY_ID`, `WASABI_SECRET_ACCESS_KEY`, `WASABI_DEFAULT_REGION`, `WASABI_BUCKET`, and `WASABI_ENDPOINT` in backend-only environment variables. Keep all credentials out of frontend/Vite configuration.
- [ ] Verify the Wasabi bucket remains private and test Laravel-generated pre-signed GET URLs with `WASABI_URL_EXPIRATION_MINUTES=240` (4 hours).
- [ ] Verify upload, primary-image replacement, deletion, failed-operation handling, browser CORS for image GETs, and expiry/refresh behavior against the real Wasabi bucket before launch.
- [ ] Configure a working SMTP mailbox, sender address, and public HTTPS `FRONTEND_URL`; send and receive a real password-reset email before enabling customer account recovery. The example `MAIL_MAILER=log` is development-only.
- [x] Commit `frontend/package-lock.json` and `backend/composer.lock`; CI verifies installs from these lockfiles. Keep them in sync with dependency manifest changes.
- [ ] Back up the production database before migrations; run migrations intentionally, create the first admin interactively, then verify public health, catalog, checkout, tracking, login, image upload, and role restrictions.

### Application-level launch decisions still open

- Checkout idempotency is implemented with a required `Idempotency-Key` UUID header and a persistent transactionally linked request record. It must pass the production database migration and end-to-end retry smoke test before live orders are accepted.
- **Confirmed policy:** pending orders reserve stock when submitted and remain pending indefinitely until authorized administration acts; there is no automatic expiry. Administration may cancel at any stage, including after dispatch or delivery. Before dispatch, cancellation restores reserved stock exactly once. After dispatch/delivery, a reason note is required and stock is not automatically restored; staff verify the physical return and adjust inventory manually.
- Late cancellation is an administrative decision at any stage. The system records who cancelled and the required note; physical return verification and any restocking after dispatch/delivery remain manual staff decisions.
- Production catalog, approved product photography, shipping zones/fees, contact details, and storefront content must be entered and verified. Demo products are not production inventory. Customer registration/login and password recovery are implemented; password-reset email delivery remains dependent on production SMTP configuration.

## Frontend build

Build in a Node-capable local or CI environment:

```bash
cd frontend
npm ci
npm run build
```

Upload the contents of `frontend/dist` to the configured frontend document root. Configure Apache fallback routing for the React application after confirming the host supports the required rewrite rules.

## Laravel API

Install production dependencies and configure the Laravel public directory as the API entry point. Route the frontend API prefix to Laravel using a same-domain rewrite or a dedicated API subdomain. The final routing configuration depends on the cPanel document-root options.

Before deploying, verify PHP 8.3+, required PHP extensions, Composer 2 availability, MySQL compatibility, HTTPS, rewrite support, upload limits, cron availability, and symlink policy. The actual hosting plan has not yet been inspected; do not treat this guide as a verified deployment recipe.

Set production values securely, especially `APP_ENV=production`, `APP_DEBUG=false`, `APP_KEY`, database credentials, allowed origins, and secure session settings. The static storefront CSP currently allows same-origin API connections (`connect-src 'self'`); if `VITE_API_BASE_URL` points to a separate API origin, add that exact HTTPS origin to `connect-src` before deployment and verify the resulting policy. Use `SESSION_DRIVER=file` and `CACHE_STORE=file` on shared hosting unless a supported database-backed store is configured. Set `SESSION_SECURE_COOKIE=true` for production HTTPS sessions; the application now defaults this setting to true whenever `APP_ENV=production` unless explicitly overridden. Account and admin API responses are marked `Cache-Control: no-store, private` to reduce sensitive-response caching. Successful privileged admin mutations are recorded in `admin_audit_logs` with actor, route, target model, response status, IP address, and user agent; request payloads are deliberately not stored. Ensure `storage/framework/sessions`, `storage/framework/cache/data`, `storage/framework/views`, `storage/logs`, and `bootstrap/cache` are writable by the PHP process. The current repository still stores product images under `backend/public/uploads/products`; this is a legacy implementation, not the approved production target. The accepted target is a private Wasabi bucket with 4-hour pre-signed GET URLs. Do not remove legacy upload protections or migrate existing image references until the Wasabi implementation and migration have passed tests.

After the database migrations, create the first administrator from the backend directory using `php artisan matrahak:make-admin admin@example.com --name="Store Admin"`. The command asks for the password interactively; do not put it in a command argument or commit it. Back up the database before migrations. Run migrations intentionally and verify permissions and API health after deployment.
