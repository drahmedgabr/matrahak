# MATRAHAK Catalog API

Base path: `/api/v1`

All catalog endpoints are public and return JSON. Prices are integer piastres (EGP × 100), not decimal pounds.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/health` | API health check |
| GET | `/categories` | Active categories with published product counts |
| GET | `/catalog-filters` | Active brands and filterable attribute values used by visible products |
| GET | `/products` | Paginated published product list |
| GET | `/products/{slug}` | Product details, images, variants, and attributes |
| GET | `/shipping-zones` | Active delivery zones and fees |
| POST | `/coupons/validate` | Validate a coupon against server-calculated cart prices |
| POST | `/orders` | Create a guest cash-on-delivery order |
| POST | `/orders/track` | Track an order using order number and phone |

### Product list query parameters

- `category`: category slug.
- `search`: matches product name and short description.
- `featured`: boolean; set to `true` to return featured products only.
- `brand`: active brand slug.
- `min_price` / `max_price`: inclusive price bounds in integer piastres; sale price is used when present.
- `attributes[slug]`: selected value for a filterable product attribute (for example, `attributes[demo-size]=2-3 سنوات`). Multiple attributes are combined against the same active variant.
- `sort`: `newest` (default), `price_asc`, or `price_desc`.
- `per_page`: 1–48; defaults to 12.

Product list results include a primary `image_url`, category, demo marker, available variants, and minimum/maximum price in piastres. Detail results also include the image gallery. For Wasabi-backed images, `image_url` and gallery `url` values are pre-signed GET URLs with a configurable 240-minute default lifetime; clients must refetch product data to obtain a fresh URL after expiry. Legacy external and local image URLs remain unchanged until migrated.

## Demo catalog visibility

`DemoCatalogSeeder` creates six sample products, categories, variants, placeholder stock, and temporary Unsplash image links. Run it only against a preview database:

```bash
php artisan migrate
php artisan db:seed --class=DemoCatalogSeeder
```

The seeder is not registered in the default database seeding flow. Every sample product is marked `is_demo: true`. Demo catalog visibility defaults to enabled outside production and disabled in production. To override intentionally, set `CATALOG_SHOW_DEMO_PRODUCTS=true` or `false` in the backend environment, then clear cached config if configuration is cached.

Demo prices and stock are fictional. Do not use them for live checkout, real stock reporting, or sales analytics. Replace the demo catalog and third-party image links with approved product data and owned/optimized images before launch.

## Response notes

- Validation failures use Laravel's standard JSON validation response.
- Unknown product slugs return HTTP 404.
- Catalog results expose only selected product fields; internal model attributes are not serialized wholesale.
- Product IDs are database identifiers, not authorization tokens.


## Guest checkout

- `POST /orders` creates a guest cash-on-delivery order.
- Required customer fields: `name`, `phone`, and `address`. The customer must also submit an active `shipping_zone_id`; email, address details, and notes are optional.
- Items contain `variant_id` and `quantity`. The server always reloads variant prices and stock; client-submitted prices are never accepted.
- The client must send a UUID in the `Idempotency-Key` header. Keep the same key for retries of the same checkout attempt. A repeated key with the same normalized payload returns the original order (HTTP 200) without reserving stock or consuming a coupon again; reusing the key with different order data returns HTTP 409. A new checkout attempt must use a new key.
- Order creation and the idempotency record are committed in one database transaction; the transaction locks requested variants, reserves stock, and records inventory movements.
- New orders use `pending_confirmation` status. Authorized administration can cancel at any stage. Before dispatch, cancellation releases reserved stock once; after dispatch/delivery, a cancellation note is required and stock is not automatically restocked until staff verify the physical return. The server calculates the delivery fee from the selected active shipping zone, applies its optional free-shipping threshold, and snapshots the selected governorate, area, and fee on the order.
- Demo products are deliberately rejected by the order endpoint. The sample catalog is for display only.


## Coupons and discounts

- `POST /api/v1/coupons/validate` accepts a coupon code and cart variant IDs/quantities. The backend reloads product prices and availability before returning the discount preview.
- `POST /api/v1/orders` optionally accepts `coupon_code`. The server locks the coupon row, checks its active window, minimum subtotal and remaining usage limit, then calculates the discount and increments usage within the order transaction.
- Coupons support percentage or fixed-piastre discounts, optional minimum order subtotal, maximum discount cap, start/end times, and a usage limit. The order stores a coupon code and discount snapshot even if the coupon is later edited or removed.
- Coupon administration is available to `super_admin` and `product_manager` roles through `GET/POST /admin-api/coupons` and `PATCH /admin-api/coupons/{id}`.

## Guest order tracking

- `POST /api/v1/orders/track` requires both `order_number` and the exact phone number submitted at checkout.
- The endpoint is rate-limited to 5 attempts per minute and returns only order status, item summary, delivery area, totals, and public status timestamps.
- Customer address, email, internal order notes, and admin-only status notes are never returned.

## Shipping administration

- `GET /api/v1/shipping-zones` returns active zones only.
- Admins with `super_admin` or `order_manager` roles can manage zones through `GET/POST /admin-api/shipping-zones` and `PATCH /admin-api/shipping-zones/{id}`.
- Each zone stores governorate, area, delivery fee in piastres, optional free-shipping threshold, estimated delivery days, active status, and display order.
- The order endpoint recalculates fees from database values; browser-submitted fees and totals are never trusted.

## Customer accounts

Customer account endpoints use the same-origin Laravel web session and CSRF protection under `/account-api`:

- `GET /account-api/csrf` initializes the session and returns the CSRF token.
- `POST /account-api/register` creates a customer account; role and active state are assigned by the server. Passwords require at least 12 characters and confirmation.
- `POST /account-api/login` and `POST /account-api/logout`; `GET /account-api/me` returns the signed-in customer profile.
- `POST /account-api/password/forgot` sends a one-time reset link when the email belongs to an active customer account. The response does not disclose whether an address is registered.
- `POST /account-api/password/reset` accepts the emailed token, email, and confirmed new password. Reset tokens expire after 60 minutes and cannot be used to reset administrator accounts.
- Registration and login are limited to 5 attempts per minute; reset-link requests are limited to 3 per minute. Existing guest checkout and guest order tracking remain available without an account.

Password reset email delivery requires production SMTP configuration. Set `FRONTEND_URL` to the public HTTPS storefront URL and configure `MAIL_MAILER=smtp`, `MAIL_HOST`, `MAIL_PORT`, `MAIL_USERNAME`, `MAIL_PASSWORD`, `MAIL_SCHEME`, `MAIL_FROM_ADDRESS`, and `MAIL_FROM_NAME`. The example environment uses the log mailer for local development only; it does not deliver email.

## Customer wishlist

Wishlist endpoints require an authenticated, active customer session and CSRF protection for write requests:

- `GET /account-api/wishlist` returns the signed-in customer's saved, currently published non-demo products.
- `POST /account-api/wishlist/{product-slug}` saves a published non-demo product. Repeating the request is safe and does not create duplicates.
- `DELETE /account-api/wishlist/{product-slug}` removes the product from that customer's list.
- `GET /account-api/orders` returns the authenticated customer's paginated order history.
- `GET /account-api/orders/{order-id}` returns that customer's items, totals, delivery area and public status timeline. Orders belonging to another account return 404.
- New checkout orders made during an authenticated customer session are associated with that account. Historical guest orders stay unlinked and continue to use order-number and phone tracking; no automatic phone-number matching is performed.
- `GET /account-api/orders` returns the authenticated customer's paginated order history.
- `GET /account-api/orders/{order-id}` returns that customer's order items, totals, delivery area, and public status timeline. Orders belonging to other customers return 404.
- New orders placed during an authenticated customer session are associated with that account. Existing guest orders remain unlinked and must still be tracked using order number and phone; no automatic phone-number matching is performed.
- Wishlist records are stored per customer and remain available across devices. Guest users and administrator accounts cannot access these endpoints; guest checkout remains unchanged.

## Admin API

Admin routes use the same-origin Laravel web session and CSRF protection under `/admin-api`:

- `GET /admin-api/csrf` — initialize a CSRF token.
- `POST /admin-api/login` — email/password login, limited to 5 attempts per minute.
- `GET /admin-api/me` and `POST /admin-api/logout`.
- `GET /admin-api/dashboard` — overview KPIs; only delivered orders contribute to revenue.
- `GET /admin-api/orders`, `GET /admin-api/orders/{id}`, `PATCH /admin-api/orders/{id}/status`.
- `GET /api/v1/storefront` returns public store settings and banners active within their scheduled window.
- `GET/PUT /admin-api/storefront/settings` manages public contact, announcement and social settings; `GET/POST /admin-api/storefront/banners`, `PATCH/DELETE /admin-api/storefront/banners/{id}` manages homepage banners. Storefront configuration is restricted to `super_admin`.
- `GET/POST /admin-api/brands`, `PATCH/DELETE /admin-api/brands/{id}`; brands with linked products cannot be deleted and should be deactivated instead.
- `GET/POST /admin-api/categories`, `PATCH/DELETE /admin-api/categories/{id}`.
- `GET /admin-api/attributes` supplies configured variant values.
- `POST /admin-api/products/{id}/images` accepts one image per request (JPEG, PNG, WebP; up to 5 MB) and stores it in the private Wasabi bucket. Send multipart `image`; optionally send `is_primary=true` to make it the primary image while retaining the previous image in the gallery. `DELETE /admin-api/products/{id}/images/{image}` removes only that product's image object and record; deleting the primary image promotes the next gallery image.
- `GET/POST /admin-api/products`, `PATCH/DELETE /admin-api/products/{id}`, `PATCH /admin-api/variants/{id}`.
- Catalog management is limited to `super_admin` and `product_manager`; order management is limited to `super_admin`, `order_manager`, and `customer_support`.

Admin accounts are not self-registered. After migrations, create the first account from the backend CLI with `php artisan matrahak:make-admin admin@example.com --name="Store Admin"`. The command prompts for a password (minimum 12 characters). Never put a real admin password in source control or a seed file.

Roles currently supported: `super_admin`, `product_manager`, `order_manager`, and `customer_support`. Order access is restricted to super admins, order managers, and customer support. Product-management screens and finer-grained permissions remain future work.
