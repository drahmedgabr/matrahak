# MATRAHAK Catalog API

Base path: `/api/v1`

All catalog endpoints are public and return JSON. Prices are integer piastres (EGP × 100), not decimal pounds.

## Endpoints

| Method | Path | Purpose |
|---|---|---|
| GET | `/health` | API health check |
| GET | `/categories` | Active categories with published product counts |
| GET | `/products` | Paginated published product list |
| GET | `/products/{slug}` | Product details, images, variants, and attributes |

### Product list query parameters

- `category`: category slug.
- `search`: matches product name and short description.
- `featured`: boolean; set to `true` to return featured products only.
- `per_page`: 1–48; defaults to 12.

Product list results include a primary `image_url`, category, demo marker, available variants, and minimum/maximum price in piastres. Detail results also include the image gallery.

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
- Required customer fields: `name`, `phone`, `city`, and `address`. Email, address details, and notes are optional.
- Items contain `variant_id` and `quantity`. The server always reloads variant prices and stock; client-submitted prices are never accepted.
- Order creation runs in a database transaction, locks requested variants, reserves stock, and records inventory movements.
- New orders use `pending_confirmation` status. Delivery fees are not yet configured and are confirmed with the customer before acceptance; the initial total is the merchandise subtotal.
- Demo products are deliberately rejected by the order endpoint. The sample catalog is for display only.
