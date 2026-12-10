# Yardek Coffee API — Development Setup

## Runtime
Laravel 13.46+, PHP 8.3+, PostgreSQL 15+, Laravel Sanctum bearer tokens.

## Railway services
- Web UI: `yardek-coffee-erp-web`
- API: `yardek-coffee-erp-api` (Dockerfile in this folder)
- Database: `Postgres` (private Railway network)

The API container runs migrations before starting the HTTP server. Keep `APP_DEBUG=false` and never expose database credentials publicly.

## One-time bootstrap
After the API first deploys and migrations complete:
1. Set `YARDEK_ADMIN_EMAIL` and a strong `YARDEK_ADMIN_PASSWORD` on the API service in Railway.
2. Open the API service shell and run `php artisan yardek:create-admin`.
3. Run `php artisan yardek:bootstrap-inventory` to create the central warehouse, transit location and standard units.
4. Remove `YARDEK_ADMIN_PASSWORD` from Railway variables after the admin account is created.
5. Log in with `POST /api/auth/login`; store the returned bearer token securely.

## Initial API endpoints
- `GET /api/health` — public health check
- `POST /api/auth/login`, `POST /api/auth/logout`, `GET /api/auth/me`
- `GET/POST /api/outlets`
- `GET/POST /api/ingredients`
- `GET/POST /api/suppliers`
- `GET /api/units`
- `GET /api/inventory/locations`
- `GET /api/inventory/balances`
- `GET /api/inventory/movements`
- `POST /api/inventory/receipts`, `POST /api/inventory/receipts/{id}/post`
- `POST /api/inventory/transfers`
- `POST /api/inventory/transfers/{id}/approve`
- `POST /api/inventory/transfers/{id}/dispatch`
- `POST /api/inventory/transfers/{id}/receive`
- `POST /api/inventory/counts`, `POST /api/inventory/counts/{id}/post`

All endpoints except health and login require a Sanctum bearer token. Transfer dispatch and receive requests require an `Idempotency-Key` header. Do not share access tokens in chat or source control.

## Important development limitation
This is an initial inventory API foundation, not yet a production-ready ERP. Before live use, add automated tests, rate limits, more granular audit and permissions, reversal workflows, supplier purchase orders, unit conversions, costing policy, backup/restore drills, monitoring and security review.


## Initial deployment

The Railway start command runs the migrations and idempotent bootstrap commands for the owner account, standard inventory locations, and the five starter outlets before starting the API server.

Deployment note: The Railway API start command runs migrations and then starts the HTTP server.


Deployment note: API startup runs migrations through an explicit shell and then replaces the shell with the Laravel HTTP server so the process remains attached to Railway's runtime.


Initial setup commands are executed idempotently during API startup: owner account, standard units, central warehouse, transit location, and five outlet locations are bootstrapped from the configured environment.
