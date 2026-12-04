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

Do not commit the real `.env` file. Configure production secrets outside the web document root.
