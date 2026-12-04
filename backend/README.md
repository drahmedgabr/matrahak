# MATRAHAK Backend

Laravel REST API for the MATRAHAK storefront and administration dashboard.

## Requirements

- PHP 8.2 or newer
- Composer 2
- MySQL 8.0+ (confirm the exact version supported by the hosting account)

> Hosting compatibility is not yet verified. Check the Namecheap cPanel PHP selector and required extensions before production deployment. This starter currently targets Laravel 12 / PHP 8.2+.

## Local setup

```bash
cp .env.example .env
composer install
php artisan key:generate
php artisan migrate
php artisan serve
```

The initial API health endpoint is `GET /api/v1/health`.

Do not commit the real `.env` file. Configure production secrets outside the web document root.
