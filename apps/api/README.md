# YTP API (Laravel)

Laravel 13 REST API for the Youth Talent Portal. It runs in Docker (PHP 8.5 FPM
behind nginx); PHP and Composer are not needed on the host (D-003).

## Status (M0–M1)

- Laravel 13.44.1, PostgreSQL 18, Redis 8 (cache, sessions, queues)
- Sanctum 4.5 SPA cookie authentication (M1): registration, login, logout,
  email verification, password reset, account self-service (see ARCHITECTURE 4.3)
- Roles and permissions from `config/rbac.php` (`RbacSeeder`), IAZ user
  administration and an append-only audit log (M1)
- Versioned routes under `/api/v1`; JSON responses for all API errors
- `GET /api/v1/health`: database, Redis and storage checks (200 ok / 503 degraded)
- S3 disks `s3-private` and `s3-public` (MinIO locally) with a least-privilege user
- Structured JSON logs to stderr
- UUID primary keys on domain tables; argon2id password hashing
- PHPUnit tests against PostgreSQL (`ytp_test`): Unit, Feature, Integration

## Common commands (from the repository root)

```powershell
docker compose exec api php artisan test          # all tests
docker compose exec api php artisan test --testsuite=Integration
docker compose exec api ./vendor/bin/pint --test  # code style
docker compose exec api php artisan migrate --seed      # also syncs roles and permissions
docker compose exec api php artisan ytp:create-super-admin
docker compose exec api php artisan route:list
docker compose exec api composer require vendor/package
```

## Layout notes

| Path | Purpose |
|---|---|
| `routes/api.php` | `/api/v1` routes (prefix set in `bootstrap/app.php`) |
| `app/Http/Controllers/Api/V1/` | Versioned controllers |
| `app/Services/Health/HealthChecker.php` | Dependency checks for `/health` |
| `app/Modules/Identity/` | Auth, account, roles, user administration (`routes.php`, controllers, policy, service provider) |
| `app/Modules/Audit/` | Audit logger, model and read-only API |
| `config/rbac.php` | Roles, permissions, workspaces: the single source of truth |
| `tests/Integration/` | Tests that use the real Docker services |

Further modules (`app/Modules/<Module>`, ARCHITECTURE 4.1) arrive from M2.
