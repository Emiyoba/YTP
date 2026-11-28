# YTP API (Laravel)

Laravel 13 REST API for the Youth Talent Portal. It runs in Docker (PHP 8.5 FPM
behind nginx); PHP and Composer are not needed on the host (D-003).

## Status (M0)

- Laravel 13.44.1, PostgreSQL 18, Redis 8 (cache, sessions, queues)
- Sanctum 4.5 installed and configured for SPA cookie auth: stateful API
  middleware, CORS with credentials for the web origin, `/sanctum/csrf-cookie`.
  **No authentication endpoints yet (M1).**
- Versioned routes under `/api/v1`; JSON responses for all API errors
- `GET /api/v1/health`: database, Redis and storage checks (200 ok / 503 degraded)
- S3 disks `s3-private` and `s3-public` (MinIO locally) with a least-privilege user
- Structured JSON logs to stderr
- UUID primary keys on `users`; Sanctum tokens use UUID morphs
- PHPUnit tests against PostgreSQL (`ytp_test`): Unit, Feature, Integration

## Common commands (from the repository root)

```powershell
docker compose exec api php artisan test          # all tests
docker compose exec api php artisan test --testsuite=Integration
docker compose exec api ./vendor/bin/pint --test  # code style
docker compose exec api php artisan migrate
docker compose exec api php artisan route:list
docker compose exec api composer require vendor/package
```

## Layout notes

| Path | Purpose |
|---|---|
| `routes/api.php` | `/api/v1` routes (prefix set in `bootstrap/app.php`) |
| `app/Http/Controllers/Api/V1/` | Versioned controllers |
| `app/Services/Health/HealthChecker.php` | Dependency checks for `/health` |
| `tests/Integration/` | Tests that use the real Docker services |

Modules (`app/Modules/<Module>`, ARCHITECTURE 4.1) are introduced from M1.
