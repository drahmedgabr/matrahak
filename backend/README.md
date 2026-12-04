# MATRAHAK Backend

Laravel REST API for the MATRAHAK storefront and administration dashboard.

## Requirements

- PHP 8.3–8.5 (the supplied hosting PHP information reports 8.5.13)
- Composer 2
- MySQL with InnoDB and utf8mb4 support (confirm the exact server version in cPanel)
- PHP extensions required by Laravel, including PDO MySQL, Mbstring, OpenSSL, Tokenizer, XML, Ctype, JSON, and BCMath

This project targets Laravel 13.x and PHP `^8.3`. Hosting compatibility still requires checking that the CLI PHP version matches the web PHP version and that Composer can install dependencies on the account.

## Local setup

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

The initial API health endpoint is `GET /api/v1/health`.

## Initial catalog schema

The first migration set creates:

- Categories with optional parent categories.
- Brands.
- Products and product images.
- Product attributes and their selectable values (for example, size and color).
- Product variants with unique SKUs, stock quantities, and prices stored as integer piastres.
- Variant-to-attribute-value assignments.
- Inventory movement history.

Prices are stored in piastres to avoid floating-point rounding. For example, EGP 125.50 is stored as 12550. The API layer must convert this value for display and must never trust a price submitted by the browser.

Run `php artisan migrate:status` to inspect migration state and `php artisan migrate:rollback` only when you understand the impact on existing data.

## Demo catalog (preview only)

After installing dependencies and configuring a **non-production preview database**, run:

```bash
php artisan migrate
php artisan db:seed --class=DemoCatalogSeeder
```

The demo seeder creates sample categories, a demo brand, size/color attributes, six sample products, variants, placeholder inventory, and Unsplash image URLs. It is intentionally separate from the default seeding flow and can be rerun without creating duplicate demo products.

Demo product records have `is_demo = true` and use `demo-` slugs / `DEMO-` SKUs. Their prices and stock are fictional; do not use them to accept real orders or report actual inventory. Do not run this seeder against production data. Replace the demo records and images when the real catalog is ready.

The preview images are temporary third-party hotlinks. Their availability, performance, and continued suitability are not guaranteed; for production, obtain approved product photography and store optimized copies in your own media storage. Unsplash photo references used here: [baby outfit flat lay](https://unsplash.com/photos/baby-clothes-sandals-and-toy-camera-flat-lay-72l_I4s-hss), [kids clothing display](https://unsplash.com/photos/a-closet-full-of-clothes-SkWflzXpvcw), and [children's outfit portrait](https://unsplash.com/photos/a-young-boy-wearing-a-vest-and-tie-EZe0ZvC1u_c).

Do not commit the real `.env` file. Configure production secrets outside the web document root.
